<?php

namespace App\Enums;

enum DemandType: string
{
    case Groceries = 'course';
    case Service = 'service';
    case House = 'maison';
    case Construction = 'construction';

    public function label(): string
    {
        return match ($this) {
            self::Groceries => 'Course',
            self::Service => 'Service',
            self::House => 'Maison vide',
            self::Construction => 'Construction',
        };
    }
}
