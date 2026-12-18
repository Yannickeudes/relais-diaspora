<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Comptes de démonstration (mots de passe documentés dans le README).
        $accounts = [
            ['name' => 'Cliente Demo', 'email' => 'client@demo.relais', 'role' => UserRole::Client, 'status' => 'active'],
            ['name' => 'Livreur Demo', 'email' => 'livreur@demo.relais', 'role' => UserRole::Provider, 'status' => 'active', 'validated_at' => now()],
            ['name' => 'Responsable Demo', 'email' => 'responsable@demo.relais', 'role' => UserRole::Manager, 'status' => 'active'],
            ['name' => 'Admin Demo', 'email' => 'admin@demo.relais', 'role' => UserRole::Admin, 'status' => 'active'],
        ];

        foreach ($accounts as $a) {
            User::updateOrCreate(
                ['email' => $a['email']],
                [
                    'name' => $a['name'],
                    'password' => Hash::make('Demo2026!'),
                    'role' => $a['role'],
                    'status' => $a['status'],
                    'validated_at' => $a['validated_at'] ?? null,
                    'public_alias' => Str::slug(Str::before($a['name'], ' ')).'-'.random_int(1000, 9999),
                ]
            );
        }
    }
}
