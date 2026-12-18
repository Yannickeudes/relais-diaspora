<?php

use App\Models\Mission;

it('bloque un message avec coordonnées et crée une alerte', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);

    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/messages", [
        'body' => 'Mon numéro est 90 12 34 56, appelle-moi',
    ])->assertUnprocessable();

    expect(\App\Models\Alert::count())->toBeGreaterThan(0)
        ->and($mission->messages()->count())->toBe(0);
});

it('masque un message ambigu et le marque comme filtré', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);

    $response = actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/messages", [
        'body' => 'Discutons sur whatsapp pour convenir des détails',
    ]);

    $response->assertCreated();
    $message = $mission->messages()->first();
    expect($message->was_filtered)->toBeTrue()
        ->and($message->body)->not->toContain('whatsapp');
});

it('laisse passer un message normal', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);

    actingAsApi($client)->postJson("/api/v1/missions/{$mission->id}/messages", [
        'body' => 'Bonjour, la course est-elle toujours prévue demain ?',
    ])->assertCreated();
});

it('interdit l\'accès à une mission à un tiers', function () {
    $client = makeUser();
    $provider = makeProvider();
    $stranger = makeUser();
    $mission = makeMission($client, $provider);

    actingAsApi($stranger)->getJson("/api/v1/missions/{$mission->id}")->assertForbidden();
    actingAsApi($stranger)->getJson("/api/v1/missions/{$mission->id}/messages")->assertForbidden();
});

it('réserve le back-office aux responsables', function () {
    $client = makeUser();
    actingAsApi($client)->getJson('/api/v1/admin/alerts')->assertForbidden();
});
