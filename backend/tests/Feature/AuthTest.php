<?php

use App\Models\User;

it('enregistre un client et renvoie un jeton', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Awa Test',
        'email' => 'awa@test.dev',
        'password' => 'motdepasse123',
        'password_confirmation' => 'motdepasse123',
        'role' => 'client',
    ]);

    $response->assertCreated()->assertJsonStructure(['user' => ['id', 'public_alias'], 'token']);
    expect(User::where('email', 'awa@test.dev')->first()->status)->toBe('active');
});

it('met un intervenant en attente de validation', function () {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Koffi Test',
        'email' => 'koffi@test.dev',
        'password' => 'motdepasse123',
        'password_confirmation' => 'motdepasse123',
        'role' => 'intervenant',
    ])->assertCreated();

    expect(User::where('email', 'koffi@test.dev')->first()->status)->toBe('pending');
});

it('refuse la connexion avec un mauvais mot de passe', function () {
    $user = makeUser();
    $this->postJson('/api/v1/auth/login', [
        'email' => $user->email,
        'password' => 'mauvais',
    ])->assertUnprocessable();
});

it('connecte avec OTP simulé', function () {
    $user = makeUser();
    $otp = app(\App\Domain\Identity\OtpService::class);
    $code = $otp->generate($user->email);

    $this->postJson('/api/v1/auth/otp/verify', [
        'email' => $user->email,
        'code' => $code,
    ])->assertOk()->assertJsonStructure(['token']);
});

it('ne révèle jamais email ni téléphone d\'un autre utilisateur', function () {
    $client = makeUser();
    $provider = makeProvider();
    $mission = makeMission($client, $provider);

    actingAsApi($provider)
        ->getJson("/api/v1/missions/{$mission->id}")
        ->assertOk()
        ->assertJsonMissing(['email' => $client->email])
        ->assertJsonMissing(['phone' => $client->phone]);
});
