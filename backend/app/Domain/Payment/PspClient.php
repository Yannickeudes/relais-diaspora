<?php

namespace App\Domain\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Client du simulateur de prestataire de paiement (PSP).
 * En production, remplacer par l'API d'un acteur agréé — jamais d'argent réel ici.
 */
class PspClient
{
    public function __construct(
        private readonly string $baseUrl = '',
        private readonly string $secret = '',
        private readonly int $timeout = 10,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            rtrim((string) config('services.psp.url'), '/'),
            (string) config('services.psp.webhook_secret'),
        );
    }

    /**
     * Initie une autorisation de fonds auprès du PSP.
     * Retourne la référence PSP.
     */
    public function authorize(Payment $payment): string
    {
        $reference = 'psp_'.Str::lower(Str::random(20));

        $response = Http::timeout($this->timeout)
            ->withHeaders(['X-Signature' => $this->sign($reference.'|'.$payment->amount.'|'.$payment->currency)])
            ->post($this->baseUrl.'/charges', [
                'reference' => $reference,
                'amount' => (int) $payment->amount,
                'currency' => $payment->currency,
                'metadata' => ['payment_id' => $payment->id, 'mission_id' => $payment->mission_id],
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('PSP indisponible : '.$response->status());
        }

        return $reference;
    }

    /**
     * Demande le versement au prestataire.
     * $amount null = solde restant du séquestre (versement final) ;
     * $milestone = true pour une libération partielle (jalon F16), qui ne
     * change pas l'état du paiement et déclenche l'événement `milestone.released`.
     */
    public function requestPayout(Payment $payment, ?int $amount = null, bool $milestone = false): void
    {
        $payload = [
            'charge_reference' => $payment->psp_reference,
            'payment_id' => $payment->id,
            'kind' => $milestone ? 'milestone' : 'full',
        ];
        if ($amount !== null) {
            $payload['amount'] = $amount;
        }

        $response = Http::timeout($this->timeout)
            ->withHeaders(['X-Signature' => $this->sign('payout|'.$payment->psp_reference.'|'.($amount ?? 'full'))])
            ->post($this->baseUrl.'/payouts', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('PSP versement refusé : '.$response->status());
        }
    }

    /** Signature HMAC-SHA256 partagée avec le simulateur. */
    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret);
    }

    /**
     * Vérifie un webhook entrant : signature HMAC + horodatage (anti-rejeu 5 min).
     */
    public function verifyWebhook(string $rawBody, ?string $signature, ?string $timestamp): bool
    {
        if ($signature === null || $timestamp === null) {
            return false;
        }

        // Anti-rejeu : horodatage à ±5 minutes.
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$rawBody, $this->secret);

        return hash_equals($expected, $signature);
    }
}
