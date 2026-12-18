<?php

namespace App\Domain\Calls;

use App\Models\User;
use RuntimeException;

/**
 * Jetons d'appel audio LiveKit : courte durée, identité = pseudonyme,
 * délivrés uniquement aux participants de la mission.
 */
class LiveKitTokenService
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $apiSecret,
        private readonly string $url,
        private readonly int $ttl = 600,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            (string) config('services.livekit.api_key'),
            (string) config('services.livekit.api_secret'),
            (string) config('services.livekit.url'),
            (int) config('services.livekit.token_ttl', 600),
        );
    }

    /**
     * Génère un jeton d'accès à la salle `mission-{id}`.
     * L'identité exposée est le pseudonyme public, jamais le nom ni le contact.
     */
    public function tokenFor(User $user, int $missionId): array
    {
        $room = 'mission-'.$missionId;
        $identity = 'u'.$user->id.'-'.$user->public_alias;

        // JWT HS256 minimal (compatible LiveKit).
        $header = $this->b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $now = time();
        $payload = $this->b64(json_encode([
            'iss' => $this->apiKey,
            'sub' => $identity,
            'name' => $user->public_alias,
            'nbf' => $now - 10,
            'exp' => $now + $this->ttl,
            'video' => [
                'room' => $room,
                'roomJoin' => true,
            ],
            'metadata' => json_encode(['user_id' => $user->id, 'alias' => $user->public_alias]),
        ]));
        $signature = $this->b64(hash_hmac('sha256', $header.'.'.$payload, $this->apiSecret, true));

        return [
            'token' => $header.'.'.$payload.'.'.$signature,
            'url' => $this->url,
            'room' => $room,
            'identity' => $identity,
            'expires_in' => $this->ttl,
        ];
    }

    private function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
