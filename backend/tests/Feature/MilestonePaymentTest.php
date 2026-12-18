<?php

use App\Enums\PaymentStatus;
use App\Models\MissionStep;
use App\Models\Payment;
use App\Models\PaymentMilestone;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake([
        'simulator/*' => Http::response(['ok' => true, 'reference' => 'psp_test'], 200),
        '*' => Http::response(['ok' => true], 200),
    ]);
});

function escrowedPayment(\App\Models\Mission $mission, int $amount = 30000): Payment
{
    return Payment::create([
        'mission_id' => $mission->id,
        'amount' => $amount,
        'status' => PaymentStatus::Escrowed,
        'idempotency_key' => 'ms-'.fake()->unique()->numberBetween(1, 999999),
        'psp_reference' => 'psp_ref_'.fake()->unique()->numberBetween(1, 999999),
        'escrowed_at' => now(),
    ]);
}

it('libère un jalon de paiement sans changer l\'état du séquestre', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);
    $payment = escrowedPayment($mission);
    $step = MissionStep::create([
        'mission_id' => $mission->id,
        'author_id' => $provider->id,
        'type' => 'jalon',
        'note' => 'Fondations coulées',
        'amount' => 12000,
    ]);

    actingAsApi($client)
        ->postJson("/api/v1/missions/{$mission->id}/steps/{$step->id}/release")
        ->assertCreated();

    $milestone = PaymentMilestone::firstOrFail();
    expect($milestone->status)->toBe(PaymentMilestone::RELEASED)
        ->and($milestone->amount)->toBe(12000)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Escrowed); // état global inchangé

    // Le versement PSP partiel a été demandé.
    Http::assertSent(fn ($r) => str_contains($r->url(), '/payouts')
        && $r['kind'] === 'milestone'
        && $r['amount'] === 12000);

    // Journal : événement même-statut (pas de transition).
    $event = $payment->events()->latest('id')->first();
    expect($event->from_status)->toBe('sequestre')
        ->and($event->to_status)->toBe('sequestre')
        ->and($event->payload['kind'])->toBe('jalon_libere');
});

it('refuse un second appel sur le même jalon (idempotence métier)', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);
    $payment = escrowedPayment($mission);
    $step = MissionStep::create([
        'mission_id' => $mission->id,
        'author_id' => $provider->id,
        'type' => 'jalon',
        'amount' => 12000,
    ]);

    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/steps/{$step->id}/release")->assertCreated();
    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/steps/{$step->id}/release")->assertUnprocessable();
    expect(PaymentMilestone::count())->toBe(1);
});

it('refuse la libération si le total des jalons dépasse le séquestre', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);
    $payment = escrowedPayment($mission, 20000);
    // Deux jalons de 15000 → total 30000 > 20000 séquestrés.
    $s1 = MissionStep::create(['mission_id' => $mission->id, 'author_id' => $provider->id, 'type' => 'jalon', 'amount' => 15000]);
    $s2 = MissionStep::create(['mission_id' => $mission->id, 'author_id' => $provider->id, 'type' => 'jalon', 'amount' => 15000]);

    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/steps/{$s1->id}/release")->assertCreated();
    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/steps/{$s2->id}/release")->assertUnprocessable();
    expect(PaymentMilestone::where('status', PaymentMilestone::RELEASED)->count())->toBe(1);
});

it('interdit au prestataire de libérer un jalon', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);
    escrowedPayment($mission);
    $step = MissionStep::create(['mission_id' => $mission->id, 'author_id' => $provider->id, 'type' => 'jalon', 'amount' => 5000]);

    actingAsApi($provider)->postJson("/api/v1/missions/{$mission->id}/steps/{$step->id}/release")->assertUnprocessable();
});
