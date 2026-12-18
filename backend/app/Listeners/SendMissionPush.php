<?php

namespace App\Listeners;

use App\Domain\Notifications\PushService;
use App\Events\MessagePosted;
use App\Events\MissionStepDeclared;
use App\Events\PaymentStatusChanged;
use Illuminate\Support\Facades\Log;

/**
 * F15 — transforme les événements métier diffusés en notifications Web Push.
 * La charge utile est volontairement générique (pas de contenu de message,
 * pas de montant, pas de coordonnées) : le détail reste derrière l'auth.
 */
class SendMissionPush
{
    public function __construct(private readonly PushService $push) {}

    public function handle(MessagePosted|MissionStepDeclared|PaymentStatusChanged $event): void
    {
        try {
            [$mission, $recipients, $title, $body] = match (true) {
                $event instanceof MessagePosted => $this->fromMessage($event),
                $event instanceof MissionStepDeclared => $this->fromStep($event),
                default => $this->fromPayment($event),
            };

            $this->push->notifyUsers(
                $recipients,
                $title,
                $body,
                '/missions/'.$mission->id,
            );
        } catch (\Throwable $e) {
            // Le push ne doit jamais faire échouer le flux métier.
            Log::warning('webpush: notification non envoyée', ['error' => $e->getMessage()]);
        }
    }

    /** @return array{0: \App\Models\Mission, 1: array<int>, 2: string, 3: string} */
    private function fromMessage(MessagePosted $event): array
    {
        $message = $event->message->loadMissing('mission');
        $mission = $message->mission;

        return [
            $mission,
            $this->participantsExcept($mission, $message->user_id),
            'Nouveau message',
            'Vous avez reçu un message sur une mission.',
        ];
    }

    /** @return array{0: \App\Models\Mission, 1: array<int>, 2: string, 3: string} */
    private function fromStep(MissionStepDeclared $event): array
    {
        $step = $event->step->loadMissing('mission');
        $mission = $step->mission;

        return [
            $mission,
            $this->participantsExcept($mission, $step->author_id),
            'Étape de mission',
            'Une nouvelle étape a été déclarée sur votre mission.',
        ];
    }

    /** @return array{0: \App\Models\Mission, 1: array<int>, 2: string, 3: string} */
    private function fromPayment(PaymentStatusChanged $event): array
    {
        $payment = $event->payment->loadMissing('mission');
        $mission = $payment->mission;

        return [
            $mission,
            [$mission->client_id, $mission->provider_id],
            'Paiement mis à jour',
            'Le statut de votre paiement a changé.',
        ];
    }

    /** @return array<int> */
    private function participantsExcept(\App\Models\Mission $mission, ?int $excludeUserId): array
    {
        return array_values(array_filter(
            [$mission->client_id, $mission->provider_id],
            fn (?int $id) => $id !== null && $id !== $excludeUserId,
        ));
    }
}
