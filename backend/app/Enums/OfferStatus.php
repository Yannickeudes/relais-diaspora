<?php

namespace App\Enums;

enum OfferStatus: string
{
    case Pending = 'en_attente';
    case Accepted = 'acceptee';
    case Rejected = 'refusee';
    case Withdrawn = 'retiree';
}
