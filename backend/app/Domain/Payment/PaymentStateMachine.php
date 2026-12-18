<?php

namespace App\Domain\Payment;

use App\Enums\PaymentStatus;
use DomainException;

/**
 * Machine à états du paiement — transitions autorisées, contrôlées côté serveur.
 * Toute transition non prévue est refusée.
 */
class PaymentStateMachine
{
    /**
     * @var array<string, string[]> from => [to, ...]
     */
    private const TRANSITIONS = [
        'initie' => ['attente_fonds', 'litige'],
        'attente_fonds' => ['sequestre', 'litige', 'rembourse'],
        'sequestre' => ['versement_envoye', 'litige'],
        'versement_envoye' => ['attente_confirmation', 'litige'],
        'attente_confirmation' => ['cloture', 'litige'],
        'litige' => ['cloture', 'rembourse'], // décision d'un responsable
        'cloture' => [],
        'rembourse' => [],
    ];

    /** Transitions déclenchées par un webhook PSP (signature vérifiée en amont). */
    private const PSP_EVENTS = [
        'charge.authorized' => ['initie' => 'attente_fonds'],
        'escrow.funded' => ['attente_fonds' => 'sequestre'],
        'payout.sent' => ['versement_envoye' => 'attente_confirmation'],
        'payout.failed' => ['versement_envoye' => 'litige'],
        'capture.failed' => ['attente_fonds' => 'rembourse'],
    ];

    public static function canTransition(PaymentStatus $from, PaymentStatus $to): bool
    {
        return in_array($to->value, self::TRANSITIONS[$from->value] ?? [], true);
    }

    /**
     * Résout la transition cible pour un événement PSP.
     * Retourne null si l'événement n'est pas applicable dans l'état courant.
     */
    public static function transitionForPspEvent(string $event, PaymentStatus $current): ?PaymentStatus
    {
        $map = self::PSP_EVENTS[$event] ?? null;
        if ($map === null) {
            return null;
        }

        $target = $map[$current->value] ?? null;

        return $target !== null ? PaymentStatus::from($target) : null;
    }

    /**
     * Valide et retourne la transition, ou lève une exception.
     */
    public static function assertTransition(PaymentStatus $from, PaymentStatus $to): void
    {
        if (! self::canTransition($from, $to)) {
            throw new DomainException(
                "Transition de paiement interdite : {$from->value} → {$to->value}"
            );
        }
    }
}
