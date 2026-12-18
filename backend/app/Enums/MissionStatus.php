<?php

namespace App\Enums;

enum MissionStatus: string
{
    case Attributed = 'attribuee';
    case InProgress = 'en_cours';
    case ProofSubmitted = 'preuve_deposee';
    case EnRoute = 'en_route';
    case Delivered = 'livree';
    case Confirmed = 'confirmee';
    case Cancelled = 'annulee';
    case Disputed = 'litige';

    public function label(): string
    {
        return match ($this) {
            self::Attributed => 'Attribuée',
            self::InProgress => 'En cours',
            self::ProofSubmitted => 'Preuve déposée',
            self::EnRoute => 'En route',
            self::Delivered => 'Livrée',
            self::Confirmed => 'Confirmée',
            self::Cancelled => 'Annulée',
            self::Disputed => 'Litige',
        };
    }
}
