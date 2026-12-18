<?php

namespace App\Enums;

enum DemandStatus: string
{
    case Open = 'publiee';
    case Attributed = 'attribuee';
    case InProgress = 'en_cours';
    case Completed = 'cloturee';
    case Cancelled = 'annulee';
}
