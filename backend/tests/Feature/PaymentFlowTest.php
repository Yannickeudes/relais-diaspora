<?php

use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    // PSP simulé : on mocke les appels HTTP du client PSP.
    Http::fake([
        'simulator/*' => Http::response(['ok' => true, 'reference' => 'psp_test'], 200),
        '*' => Http::response(['ok' => true], 200),
    ]);
});

it('déroule le paiement de bout en bout jusqu\'à la clôture', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);

    // 1. Le client paie → initié
    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/payments")
        ->assertCreated();
    $payment = Payment::firstOrFail();
    expect($payment->status)->toBe(PaymentStatus::Initiated);

    // 2. Webhooks PSP : autorisation puis fonds séquestrés
    postSignedWebhook('charge.authorized', ['payment_id' => $payment->id], 'evt_auth');
    postSignedWebhook('escrow.funded', ['payment_id' => $payment->id], 'evt_escrow');
    expect($payment->fresh()->status)->toBe(PaymentStatus::Escrowed);

    // 3. Le prestataire démarre la mission puis génère le code de remise.
    actingAsApi($provider)->postJson("/api/v1/missions/{$mission->id}/steps", [
        'type' => 'debut',
        'note' => 'Arrivée sur place.',
    ])->assertCreated();

    $code = actingAsApi($provider)
        ->postJson("/api/v1/missions/{$mission->id}/delivery-code")
        ->assertOk()->json('delivery_code');

    // 4. Le client saisit le code → versement demandé au PSP
    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/payments/confirm", [
        'code' => $code,
    ])->assertOk();
    expect($payment->fresh()->status)->toBe(PaymentStatus::DisbursementSent);

    // 5. Le PSP confirme l'envoi → attente de confirmation du prestataire
    postSignedWebhook('payout.sent', ['payment_id' => $payment->id], 'evt_payout');
    expect($payment->fresh()->status)->toBe(PaymentStatus::AwaitingConfirmation);

    // 6. Le prestataire confirme la réception → clôture
    actingAsApi($provider)->postJson("/api/v1/missions/{$mission->id}/payments/receipt")
        ->assertOk();
    expect($payment->fresh()->status)->toBe(PaymentStatus::Closed)
        ->and($payment->fresh()->closed_at)->not->toBeNull();
});

it('refuse une transition de paiement non prévue', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);
    Payment::create([
        'mission_id' => $mission->id,
        'amount' => 15000,
        'status' => PaymentStatus::Initiated,
        'idempotency_key' => 'test-key-1',
    ]);

    // confirmReceipt tente Closed depuis Initiated → transition interdite.
    actingAsApi($provider)->postJson("/api/v1/missions/{$mission->id}/payments/receipt")
        ->assertUnprocessable();
});

it('est idempotent : même clé d\'idempotence = un seul paiement', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);

    $first = actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/payments", [
        'idempotency_key' => 'same-key',
    ]);
    $first->assertCreated();

    $paymentCount = Payment::count();
    // La route refuse un second initiate (paiement existant) → on vérifie via le service.
    $service = app(\App\Domain\Payment\PaymentService::class);
    $dup = $service->initiate($mission, $client, 'same-key');
    expect(Payment::count())->toBe($paymentCount);
    expect($dup->id)->toBe(Payment::first()->id);
});

it('rejette un webhook sans signature valide', function () {
    $this->postJson('/api/v1/webhooks/psp', ['event' => 'escrow.funded'])
        ->assertUnauthorized();
});

it('accepte un webhook signé et journalise l\'événement', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);
    $payment = Payment::create([
        'mission_id' => $mission->id,
        'amount' => 15000,
        'status' => PaymentStatus::AwaitingFunds,
        'idempotency_key' => 'k',
        'psp_reference' => 'psp_ref_1',
    ]);

    postSignedWebhook('escrow.funded', ['charge_reference' => 'psp_ref_1'], 'evt_1');
    postSignedWebhook('escrow.funded', ['charge_reference' => 'psp_ref_1'], 'evt_1'); // rejeu

    expect($payment->fresh()->status)->toBe(PaymentStatus::Escrowed)
        ->and($payment->events()->where('external_id', 'evt_1')->count())->toBe(1);
});

function postSignedWebhook(string $event, array $payload, string $eventId = 'evt'): void
{
    $body = json_encode(['event' => $event, 'event_id' => $eventId, ...$payload]);
    $ts = (string) time();
    $secret = config('services.psp.webhook_secret');
    $sig = hash_hmac('sha256', $ts.'.'.$body, $secret);

    test()->call('POST', '/api/v1/webhooks/psp', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_SIGNATURE' => $sig,
        'HTTP_X_TIMESTAMP' => $ts,
    ], $body)->assertOk();
}
