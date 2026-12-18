<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Initiated = 'initie';
    case AwaitingFunds = 'attente_fonds';
    case Escrowed = 'sequestre';
    case DisbursementSent = 'versement_envoye';
    case AwaitingConfirmation = 'attente_confirmation';
    case Closed = 'cloture';
    case Disputed = 'litige';
    case Refunded = 'rembourse';

    public function label(): string
    {
        return match ($this) {
            self::Initiated => 'Initié',
            self::AwaitingFunds => 'Attente des fonds',
            self::Escrowed => 'Fonds séquestrés',
            self::DisbursementSent => 'Versement envoyé',
            self::AwaitingConfirmation => 'Attente confirmation',
            self::Closed => 'Clôturé',
            self::Disputed => 'Litige',
            self::Refunded => 'Remboursé',
        };
    }
}
