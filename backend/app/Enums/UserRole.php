<?php

namespace App\Enums;

enum UserRole: string
{
    case Client = 'client';
    case Provider = 'intervenant';
    case Manager = 'responsable';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'Client',
            self::Provider => 'Intervenant',
            self::Manager => 'Responsable',
            self::Admin => 'Administrateur',
        };
    }
}
