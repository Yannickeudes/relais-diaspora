<?php

namespace App\Domain\Notifications;

use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * F15 — Web Push (VAPID, RFC 8292 / RFC 8030).
 * Envoie des notifications chiffrées de bout en bout vers les navigateurs
 * abonnés. La charge utile ne contient aucune donnée personnelle :
 * seulement un titre générique et une URL interne à la mission.
 */
class PushService
{
    public function vapidPublicKey(): ?string
    {
        return config('push.vapid.public_key');
    }

    public function isConfigured(): bool
    {
        return (bool) (config('push.vapid.public_key') && config('push.vapid.private_key'));
    }

    /**
     * @param  array<int>  $userIds
     */
    public function notifyUsers(array $userIds, string $title, string $body, string $url = '/'): void
    {
        if (! $this->isConfigured() || $userIds === []) {
            return;
        }

        $subscriptions = PushSubscription::whereIn('user_id', $userIds)->get();
        if ($subscriptions->isEmpty()) {
            return;
        }

        $webPush = $this->webPush();
        $payload = json_encode([
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'icon' => '/icons/icon-192.png',
            'badge' => '/icons/icon-192.png',
        ], JSON_THROW_ON_ERROR);

        foreach ($subscriptions as $sub) {
            try {
                $webPush->queueNotification(
                    Subscription::create([
                        'endpoint' => $sub->endpoint,
                        'keys' => ['p256dh' => $sub->p256dh, 'auth' => $sub->auth],
                    ]),
                    $payload,
                    ['TTL' => config('push.ttl', 86400)],
                );
            } catch (\Throwable $e) {
                Log::warning('webpush: subscription invalide ignorée', ['id' => $sub->id]);
                $sub->delete();
            }
        }

        foreach ($webPush->flush() as $report) {
            // 404/410 : l'abonnement a expiré côté push service → purge locale.
            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint', $report->getEndpoint())->delete();
            } elseif (! $report->isSuccess()) {
                Log::info('webpush: envoi en échec', ['reason' => $report->getReason()]);
            }
        }
    }

    private function webPush(): WebPush
    {
        return new WebPush([
            'VAPID' => [
                'subject' => config('push.vapid.subject'),
                'publicKey' => config('push.vapid.public_key'),
                'privateKey' => config('push.vapid.private_key'),
            ],
        ]);
    }
}
