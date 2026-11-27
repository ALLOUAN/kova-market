<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Notifications on the team's phones and computers (Web Push). The push carries no content: it wakes the back-office
 * service worker (resources/views/filament/push/service-worker.blade.php), which asks the site what is new and shows
 * it. No message encryption to manage; only the VAPID signature (App\Services\Push\Vapid).
 */
class WebPush
{
    public function isConfigured(): bool
    {
        return filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'));
    }

    public function publicKey(): ?string
    {
        return config('services.webpush.public_key');
    }

    /**
     * Wakes every device of these members; a device the push service no longer knows is forgotten.
     *
     * @param  iterable<User>  $users
     * @return int devices reached
     */
    public function toUsers(iterable $users, string $topic = 'commande'): int
    {
        if (! $this->isConfigured()) {
            return 0;
        }

        $ids = Collection::make($users)->map->getKey()->all();

        return PushSubscription::query()->whereIn('user_id', $ids)->get()
            ->filter(fn (PushSubscription $subscription) => $this->send($subscription, $topic))
            ->count();
    }

    public function send(PushSubscription $subscription, string $topic = 'commande'): bool
    {
        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'TTL' => '86400',
                    'Urgency' => 'high',
                    // Several new orders while the phone is off: one notification waits, not ten.
                    'Topic' => $topic,
                    'Authorization' => Vapid::authorization(
                        $subscription->endpoint,
                        (string) config('services.webpush.public_key'),
                        (string) config('services.webpush.private_key'),
                        (string) config('services.webpush.subject'),
                    ),
                ])
                ->withBody('', 'application/octet-stream')
                ->post($subscription->endpoint);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        // Unsubscribed or expired on the device: nothing more to send there.
        if (in_array($response->status(), [404, 410], true)) {
            $subscription->delete();

            return false;
        }

        if ($response->successful()) {
            $subscription->forceFill(['last_used_at' => now()])->save();

            return true;
        }

        report(new \RuntimeException("Push refusé ({$response->status()}) : ".mb_substr($response->body(), 0, 200)));

        return false;
    }
}
