<?php

namespace App\Domain\Identity;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * OTP simulé : le code est généré côté serveur, stocké hashé en cache,
 * et « envoyé » (en démo : journalisé / renvoyé en local uniquement).
 */
class OtpService
{
    private const TTL_MINUTES = 10;

    public function generate(string $email, string $purpose = 'login'): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put($this->key($email, $purpose), hash('sha256', $code), now()->addMinutes(self::TTL_MINUTES));

        // Simulation d'envoi : en production, brancher un fournisseur SMS/e-mail.
        logger()->info('OTP simulé généré', ['email' => $email, 'purpose' => $purpose]);

        return $code;
    }

    public function verify(string $email, string $code, string $purpose = 'login'): bool
    {
        $stored = Cache::get($this->key($email, $purpose));
        if ($stored === null) {
            return false;
        }
        if (! hash_equals($stored, hash('sha256', $code))) {
            return false;
        }
        Cache::forget($this->key($email, $purpose));

        return true;
    }

    private function key(string $email, string $purpose): string
    {
        return 'otp:'.Str::lower($email).':'.$purpose;
    }
}
