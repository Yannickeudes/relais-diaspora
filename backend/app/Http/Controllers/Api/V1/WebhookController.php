<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payment\PspClient;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    /**
     * Webhook du simulateur PSP : signature HMAC + horodatage obligatoires.
     * Idempotent : un événement rejoué ne produit qu'un seul effet.
     */
    public function psp(Request $request): JsonResponse
    {
        $psp = PspClient::fromConfig();
        $raw = $request->getContent();

        $valid = $psp->verifyWebhook(
            $raw,
            $request->header('X-Signature'),
            $request->header('X-Timestamp'),
        );

        if (! $valid) {
            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        $payload = $request->json()->all();
        $event = $payload['event'] ?? null;
        $externalId = $payload['event_id'] ?? null;

        if (! is_string($event)) {
            return response()->json(['message' => 'Événement manquant.'], 422);
        }

        $payment = app(\App\Domain\Payment\PaymentService::class)
            ->applyPspEvent($event, $payload, is_string($externalId) ? $externalId : null);

        if ($payment === null) {
            return response()->json(['message' => 'Paiement inconnu.'], 404);
        }

        \App\Events\PaymentStatusChanged::dispatch($payment);

        return response()->json(['received' => true, 'status' => $payment->status->value]);
    }
}
