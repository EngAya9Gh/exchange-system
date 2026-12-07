<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Notifications on the phone/computer («اشترك في الإشعارات», 2026-12-07), as on other stores:
 *  - what reaches a user's bell (🔔) also arrives on the devices where he accepted them (PushBellNotification);
 *  - our main admin sends news and offers to our customers («إرسال إشعار»).
 * A failure here is logged and never stops the action that triggered it.
 */
class WebPushService
{
    /** The site's key pair (VAPID), made once when no WEBPUSH_* keys are in .env */
    public const KEYS_SETTING = 'webpush_vapid_keys';

    /** @var array{publicKey: string, privateKey: string}|null */
    protected ?array $keys = null;

    /** @return array{publicKey: string, privateKey: string} */
    public function keys(): array
    {
        if ($this->keys !== null) {
            return $this->keys;
        }

        $public = (string) config('services.webpush.public_key');
        $private = (string) config('services.webpush.private_key');
        if ($public !== '' && $private !== '') {
            return $this->keys = ['publicKey' => $public, 'privateKey' => $private];
        }

        $stored = json_decode((string) Setting::where('key', self::KEYS_SETTING)->value('value'), true);
        if (!is_array($stored) || empty($stored['publicKey']) || empty($stored['privateKey'])) {
            try {
                // firstOrCreate: two first visitors at the same moment still end up with one pair
                Setting::firstOrCreate(['key' => self::KEYS_SETTING], ['value' => json_encode(VAPID::createVapidKeys())]);
            } catch (\Illuminate\Database\QueryException) {
                // created by the other request in between
            }
            $stored = json_decode((string) Setting::where('key', self::KEYS_SETTING)->value('value'), true);
        }

        return $this->keys = ['publicKey' => (string) $stored['publicKey'], 'privateKey' => (string) $stored['privateKey']];
    }

    public function publicKey(): string
    {
        return $this->keys()['publicKey'];
    }

    /**
     * A device that accepted: kept for this account (a device signed in to another account before moves to this one).
     *
     * @param array{endpoint: string, keys: array{p256dh: string, auth: string}, contentEncoding?: string} $data
     */
    public function subscribe(User $user, array $data, ?string $userAgent = null): PushSubscription
    {
        $encoding = in_array($data['contentEncoding'] ?? null, ['aes128gcm', 'aesgcm'], true) ? $data['contentEncoding'] : 'aes128gcm';

        return PushSubscription::updateOrCreate(
            ['endpoint_hash' => hash('sha256', $data['endpoint'])],
            [
                'user_id' => $user->id,
                'endpoint' => $data['endpoint'],
                'public_key' => $data['keys']['p256dh'],
                'auth_token' => $data['keys']['auth'],
                'content_encoding' => $encoding,
                'user_agent' => $userAgent ? mb_substr($userAgent, 0, 255) : null,
            ],
        );
    }

    /** One message to one account's devices; the number of devices it reached */
    public function sendToUser(User $user, string $title, string $body, string $url, ?string $tag = null): int
    {
        return $this->send($user->pushSubscriptions()->get(), $this->payload($user, $title, $body, $url, $tag));
    }

    /**
     * Our customers who accepted notifications: not our team, not an agency's users (they never see our brand),
     * active accounts only. An agency owner is our customer.
     */
    public static function ourCustomers(): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'Agent']))
            ->where(fn ($q) => $q->whereNull('agency_id')
                ->orWhereIn('id', \App\Models\Agency::query()->select('owner_user_id')->whereNotNull('owner_user_id')))
            ->whereHas('pushSubscriptions');
    }

    /** «إرسال إشعار»: the same message to all these accounts' devices; the number of devices it reached */
    public function broadcast(Builder $users, string $title, string $body, string $url): int
    {
        $payload = $this->payload(null, $title, $body, $url, 'news-' . now()->timestamp);
        $sent = 0;
        PushSubscription::query()->whereIn('user_id', $users->select('users.id'))
            ->chunkById(500, function (Collection $subscriptions) use ($payload, &$sent) {
                $sent += $this->send($subscriptions, $payload);
            });

        return $sent;
    }

    /** A page of ours a notification may open: "" → home; "/sims" or our own address → itself; another site → null */
    public static function ourUrl(?string $link): ?string
    {
        $link = trim((string) $link);
        $home = rtrim(url('/'), '/');
        if ($link === '') {
            return $home;
        }
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            return $home . $link;
        }

        return $link === $home || str_starts_with($link, $home . '/') ? $link : null;
    }

    /** What the device shows: the brand the account sees (an agency's users: the agency's icon, never ours) */
    protected function payload(?User $user, string $title, string $body, string $url, ?string $tag): array
    {
        $agency = Brand::of($user);

        return [
            'title' => mb_substr(trim($title), 0, 80),
            'body' => mb_substr(trim(strip_tags($body)), 0, 240),
            'url' => $url,
            'icon' => $agency ? $agency->iconUrl() : asset('logo.png?v=2'),
            'tag' => $tag,
            'lang' => app()->getLocale(),
            'dir' => app()->getLocale() === 'ar' ? 'rtl' : 'ltr',
        ];
    }

    /** @param Collection<int, PushSubscription> $subscriptions */
    protected function send(Collection $subscriptions, array $payload): int
    {
        if ($subscriptions->isEmpty()) {
            return 0;
        }

        try {
            $expired = $this->deliver($subscriptions, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            Log::warning('Web push failed: ' . $e->getMessage());

            return 0;
        }

        // A device that uninstalled the browser, cleared the site or turned notifications off: not tried again
        if ($expired !== []) {
            PushSubscription::whereIn('endpoint_hash', array_map(fn ($e) => hash('sha256', $e), $expired))->delete();
        }

        return $subscriptions->count() - count($expired);
    }

    /**
     * Sends the payload to each device; returns the endpoints that no longer exist.
     *
     * @param Collection<int, PushSubscription> $subscriptions
     * @return list<string>
     */
    protected function deliver(Collection $subscriptions, string $payload): array
    {
        $webPush = new WebPush(
            ['VAPID' => ['subject' => $this->subject()] + $this->keys()],
            ['TTL' => 86400, 'urgency' => 'normal', 'batchSize' => 200],
        );
        $webPush->setReuseVAPIDHeaders(true);

        foreach ($subscriptions as $subscription) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $subscription->endpoint,
                'publicKey' => $subscription->public_key,
                'authToken' => $subscription->auth_token,
                'contentEncoding' => $subscription->content_encoding,
            ]), $payload);
        }

        $expired = [];
        foreach ($webPush->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                $expired[] = $report->getEndpoint();
            } elseif (!$report->isSuccess()) {
                Log::warning('Web push not delivered: ' . $report->getReason());
            }
        }

        return $expired;
    }

    /** Who sends (required by the push services): our site's address */
    protected function subject(): string
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') ? $url : 'mailto:noreply@' . (parse_url($url, PHP_URL_HOST) ?: 'localhost');
    }
}
