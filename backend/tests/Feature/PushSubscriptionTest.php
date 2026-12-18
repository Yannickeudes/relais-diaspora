<?php

use App\Models\PushSubscription;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('expose la clé publique VAPID sans authentification', function () {
    $this->getJson('/api/v1/push/vapid')
        ->assertOk()
        ->assertJsonStructure(['public_key']);
});

it('enregistre une souscription push pour un utilisateur authentifié', function () {
    $user = makeUser();

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/push/subscriptions', [
            'endpoint' => 'https://push.example.com/sub/abc123',
            'keys' => ['p256dh' => 'BP_test_key', 'auth' => 'auth_secret'],
        ])
        ->assertCreated()
        ->assertJson(['ok' => true]);

    expect(PushSubscription::where('user_id', $user->id)->count())->toBe(1);
});

it('refuse une souscription sans authentification', function () {
    $this->postJson('/api/v1/push/subscriptions', [
        'endpoint' => 'https://push.example.com/sub/abc123',
        'keys' => ['p256dh' => 'k', 'auth' => 'a'],
    ])->assertUnauthorized();
});

it('supprime une souscription appartenant à l’utilisateur', function () {
    $user = makeUser();
    $other = makeUser();

    PushSubscription::create([
        'user_id' => $user->id,
        'endpoint' => 'https://push.example.com/sub/xyz',
        'p256dh' => 'k',
        'auth' => 'a',
    ]);
    PushSubscription::create([
        'user_id' => $other->id,
        'endpoint' => 'https://push.example.com/sub/other',
        'p256dh' => 'k',
        'auth' => 'a',
    ]);

    $this->actingAs($user, 'sanctum')
        ->deleteJson('/api/v1/push/subscriptions', ['endpoint' => 'https://push.example.com/sub/xyz'])
        ->assertOk();

    expect(PushSubscription::count())->toBe(1);
});
