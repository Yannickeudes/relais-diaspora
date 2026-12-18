<?php

namespace App\Domain\Payment;

use App\Enums\PaymentStatus;
use App\Models\Mission;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Orchestrateur du paiement : transitions + journal d'écritures + idempotence.
 * Toutes les transitions passent par transitionTo() qui écrit un PaymentEvent
 * dans la même transaction et refuse les transitions non prévues.
 */
class PaymentService
{
    public function __construct(
        private readonly PspClient $psp,
    ) {}

    /**
     * Le client initie le paiement d'une mission (montant = prix de l'offre acceptée).
     * Idempotent : même clé → même paiement, aucun double effet.
     */
    public function initiate(Mission $mission, User $client, ?string $idempotencyKey = null): Payment
    {
        if ($mission->client_id !== $client->id) {
            throw new DomainException('Seul le client de la mission peut payer.');
        }

        $key = $idempotencyKey ?? (string) Str::uuid();

        // Idempotence : une clé déjà utilisée renvoie le paiement existant.
        $existing = Payment::where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        $amount = (int) $mission->offer->price;

        $payment = DB::transaction(function () use ($mission, $amount, $key) {
            $payment = Payment::create([
                'mission_id' => $mission->id,
                'amount' => $amount,
                'currency' => 'XOF',
                'status' => PaymentStatus::Initiated,
                'idempotency_key' => $key,
            ]);

            $this->record($payment, null, PaymentStatus::Initiated, 'client', ['amount' => $amount]);

            return $payment;
        });

        // Appel PSP hors transaction (effet de bord externe).
        $reference = $this->psp->authorize($payment);
        $payment->update(['psp_reference' => $reference]);
        $this->record($payment, PaymentStatus::Initiated, PaymentStatus::Initiated, 'psp', [
            'psp_reference' => $reference, 'note' => 'autorisation demandée',
        ]);

        return $payment->fresh();
    }

    /**
     * Le client valide la remise (code OTP de livraison) → demande le versement.
     */
    public function confirmDelivery(Mission $mission, User $client, string $code): Payment
    {
        $payment = $mission->payment;
        if (! $payment) {
            throw new DomainException('Aucun paiement pour cette mission.');
        }
        if ($mission->client_id !== $client->id) {
            throw new DomainException('Seul le client peut confirmer la remise.');
        }
        if (! $mission->delivery_code_hash || ! hash_equals($mission->delivery_code_hash, hash('sha256', $code))) {
            throw new DomainException('Code de remise invalide.');
        }

        return DB::transaction(function () use ($payment, $mission) {
            $this->transitionTo($payment->fresh(), PaymentStatus::DisbursementSent, 'client');
            $this->psp->requestPayout($payment->fresh());
            $mission->update(['delivered_at' => now()]);

            return $payment->fresh();
        });
    }

    /**
     * Le prestataire confirme avoir reçu les fonds → clôture.
     */
    public function confirmReceipt(Mission $mission, User $provider): Payment
    {
        $payment = $mission->payment;
        if (! $payment) {
            throw new DomainException('Aucun paiement pour cette mission.');
        }
        if ($mission->provider_id !== $provider->id) {
            throw new DomainException('Seul le prestataire peut confirmer la réception.');
        }

        return DB::transaction(function () use ($payment) {
            $this->transitionTo($payment->fresh(), PaymentStatus::Closed, 'provider');
            $payment->update(['closed_at' => now()]);
            $payment->mission->update(['confirmed_at' => now(), 'status' => \App\Enums\MissionStatus::Confirmed]);

            return $payment->fresh();
        });
    }

    /**
     * Libère un jalon de paiement (F16, construction) : le client valide une
     * étape facturée et le PSP verse le montant correspondant, sans changer
     * l'état global du paiement (qui reste 'sequestre' jusqu'à la clôture).
     * Le total des jalons ne peut pas dépasser le montant séquestré.
     */
    public function releaseMilestone(Payment $payment, \App\Models\MissionStep $step, User $actor): \App\Models\PaymentMilestone
    {
        $mission = $payment->mission;

        if ($mission->client_id !== $actor->id
            && ! in_array($actor->role, [\App\Enums\UserRole::Manager, \App\Enums\UserRole::Admin], true)) {
            throw new DomainException('Seul le client (ou un responsable) peut libérer un jalon.');
        }
        if ($payment->status !== PaymentStatus::Escrowed) {
            throw new DomainException('Les jalons ne sont libérables que depuis l\'état « fonds séquestrés ».');
        }
        if ($step->mission_id !== $mission->id || ! $step->amount || $step->amount <= 0) {
            throw new DomainException('Cette étape ne porte pas de jalon de paiement.');
        }

        $milestone = DB::transaction(function () use ($payment, $step) {
            $milestone = \App\Models\PaymentMilestone::firstOrCreate(
                ['payment_id' => $payment->id, 'mission_step_id' => $step->id],
                [
                    'amount' => $step->amount,
                    'label' => $step->note ? \Illuminate\Support\Str::limit($step->note, 80) : null,
                    'status' => \App\Models\PaymentMilestone::PENDING,
                ],
            );

            if ($milestone->status !== \App\Models\PaymentMilestone::PENDING) {
                throw new DomainException('Ce jalon a déjà été traité.');
            }

            // Garde-fou : la somme des jalons ne doit pas dépasser le séquestre.
            $total = \App\Models\PaymentMilestone::where('payment_id', $payment->id)
                ->where('status', '!=', \App\Models\PaymentMilestone::CANCELLED)
                ->sum('amount');
            if ($total > (int) $payment->amount) {
                throw new DomainException('Le total des jalons dépasse le montant séquestré.');
            }

            return $milestone;
        });

        // Appel PSP hors transaction ; le webhook 'milestone.released' est un no-op d'état.
        $this->psp->requestPayout($payment, (int) $milestone->amount, milestone: true);

        $milestone->update([
            'status' => \App\Models\PaymentMilestone::RELEASED,
            'released_at' => now(),
        ]);

        // Journal d'écriture : même statut avant/après (pas de transition d'état).
        PaymentEvent::create([
            'payment_id' => $payment->id,
            'from_status' => $payment->status->value,
            'to_status' => $payment->status->value,
            'actor' => 'client',
            'payload' => [
                'milestone_id' => $milestone->id,
                'mission_step_id' => $step->id,
                'amount' => $milestone->amount,
                'kind' => 'jalon_libere',
            ],
        ]);

        return $milestone->fresh();
    }

    /**
     * Ouvre un litige (client ou prestataire) depuis un état litigable.
     */
    public function openDispute(Payment $payment, User $actor, string $reason): Payment
    {
        if (! in_array($payment->status, [PaymentStatus::Escrowed, PaymentStatus::AwaitingConfirmation], true)) {
            throw new DomainException('Litige impossible dans l\'état actuel du paiement.');
        }

        return DB::transaction(function () use ($payment, $actor, $reason) {
            $this->transitionTo($payment->fresh(), PaymentStatus::Disputed, 'system', ['reason' => $reason, 'opened_by' => $actor->id]);
            $payment->mission->update(['status' => \App\Enums\MissionStatus::Disputed]);
            \App\Models\Dispute::create([
                'payment_id' => $payment->id,
                'mission_id' => $payment->mission_id,
                'opened_by' => $actor->id,
                'reason' => $reason,
                'status' => 'ouverte',
            ]);

            return $payment->fresh();
        });
    }

    /**
     * Décision d'un responsable sur un litige : versement ou remboursement.
     */
    public function resolveDispute(Payment $payment, User $manager, bool $releaseToProvider, string $note): Payment
    {
        if ($payment->status !== PaymentStatus::Disputed) {
            throw new DomainException('Le paiement n\'est pas en litige.');
        }
        if (! in_array($manager->role, [\App\Enums\UserRole::Manager, \App\Enums\UserRole::Admin], true)) {
            throw new DomainException('Réservé aux responsables.');
        }

        $target = $releaseToProvider ? PaymentStatus::Closed : PaymentStatus::Refunded;

        return DB::transaction(function () use ($payment, $manager, $target, $note) {
            $this->transitionTo($payment->fresh(), $target, 'manager', ['note' => $note]);
            if ($target === PaymentStatus::Closed) {
                $payment->update(['closed_at' => now()]);
            }
            $payment->dispute()?->update([
                'status' => $releaseToProvider ? 'resolue_versement' : 'resolue_remboursement',
                'resolution_note' => $note,
                'resolved_by' => $manager->id,
                'resolved_at' => now(),
            ]);

            return $payment->fresh();
        });
    }

    /**
     * Applique un événement webhook PSP. Idempotent via external_id unique.
     */
    public function applyPspEvent(string $event, array $payload, ?string $externalId): ?Payment
    {
        $payment = Payment::where('psp_reference', $payload['charge_reference'] ?? $payload['reference'] ?? '')->first()
            ?? (isset($payload['payment_id']) ? Payment::find($payload['payment_id']) : null);

        if (! $payment) {
            return null;
        }

        // Idempotence webhook : external_id déjà journalisé → no-op.
        if ($externalId && PaymentEvent::where('payment_id', $payment->id)->where('external_id', $externalId)->exists()) {
            return $payment;
        }

        $target = PaymentStateMachine::transitionForPspEvent($event, $payment->status);
        if ($target === null) {
            // Événement non applicable à l'état courant : journaliser mais ne pas échouer.
            $this->record($payment, $payment->status, $payment->status, 'psp', $payload, $externalId);

            return $payment;
        }

        return DB::transaction(function () use ($payment, $target, $payload, $externalId, $event) {
            $this->transitionTo($payment->fresh(), $target, 'psp', $payload, $externalId);
            if ($target === PaymentStatus::Escrowed) {
                $payment->update(['escrowed_at' => now()]);
            }

            return $payment->fresh();
        });
    }

    /**
     * Transition atomique : vérifie la machine à états, met à jour, journalise.
     */
    private function transitionTo(
        Payment $payment,
        PaymentStatus $to,
        string $actor,
        array $payload = [],
        ?string $externalId = null,
    ): void {
        PaymentStateMachine::assertTransition($payment->status, $to);
        $from = $payment->status;

        $payment->update(['status' => $to]);
        $this->record($payment, $from, $to, $actor, $payload, $externalId);
    }

    private function record(
        Payment $payment,
        ?PaymentStatus $from,
        PaymentStatus $to,
        string $actor,
        array $payload = [],
        ?string $externalId = null,
    ): void {
        PaymentEvent::create([
            'payment_id' => $payment->id,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'actor' => $actor,
            'external_id' => $externalId,
            'payload' => $payload ?: null,
        ]);
    }
}
