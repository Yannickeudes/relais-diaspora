<?php

namespace App\Console\Commands;

use App\Domain\Payment\PaymentService;
use App\Enums\MissionStatus;
use App\Enums\PaymentStatus;
use App\Models\Mission;
use App\Models\Payment;
use Illuminate\Console\Command;

/**
 * Litige automatique : paiement en attente de confirmation depuis plus de 72 h
 * (seuil configurable DISPUTE_TIMEOUT_HOURS) → passage en litige pour un responsable.
 */
class ExpireDisputes extends Command
{
    protected $signature = 'payments:expire-disputes';

    protected $description = 'Ouvre un litige sur les paiements non confirmés après le délai configuré';

    public function handle(PaymentService $payments): int
    {
        $hours = (int) config('payments.dispute_timeout_hours', 72);
        $cutoff = now()->subHours($hours);

        $payments = Payment::where('status', PaymentStatus::AwaitingConfirmation->value)
            ->whereHas('events', fn ($q) => $q->where('to_status', PaymentStatus::AwaitingConfirmation->value)->where('created_at', '<=', $cutoff))
            ->get();

        foreach ($payments as $payment) {
            try {
                $payments->openDispute($payment->fresh(), $payment->mission->provider, 'Délai de confirmation dépassé (72 h).');
                $this->info("Litige ouvert pour le paiement #{$payment->id}");
            } catch (\Throwable $e) {
                $this->warn("Paiement #{$payment->id} : {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
