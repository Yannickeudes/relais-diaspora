<?php

namespace App\Enums;

enum AlertType: string
{
    case ContactAttempt = 'contact_attempt';
    case ContactEscalation = 'contact_escalation';
    case ContactCircumvention = 'contact_contournement';
    case Recidivism = 'recidive';
    case PaymentDispute = 'litige_paiement';
}
