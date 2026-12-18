<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

function makeUser(array $overrides = []): User
{
    return User::create(array_merge([
        'name' => 'Test User',
        'email' => 'u'.fake()->unique()->numberBetween(1, 999999).'@test.dev',
        'public_alias' => 'alias-'.fake()->unique()->numberBetween(1000, 9999),
        'password' => Hash::make('password123'),
        'role' => 'client',
        'status' => 'active',
    ], $overrides));
}

function makeProvider(): User
{
    return makeUser(['role' => 'intervenant', 'status' => 'active', 'validated_at' => now()]);
}

function actingAsApi(User $user)
{
    return test()->actingAs($user, 'sanctum');
}
