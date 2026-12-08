<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The two WhatsApp groups our team works from (Wakeel), set from «كروبات واتساب» in the admin panel (2026-12-08;
 * the number was banned and replaced, with new groups):
 *  - transfers: Vodafone Cash transfers (was WAKEEL_WHATSAPP_GROUP_ID)
 *  - sims:      new SIM package orders, "Tele CARD" (was WAKEEL_SIM_WHATSAPP_GROUP_ID)
 * A group saved here wins; with none saved, the .env/config value is used as before.
 * The Wakeel API key stays in .env (a secret, never shown on a page).
 */
class WhatsAppGroups
{
    public const TRANSFERS = 'transfers';
    public const SIMS = 'sims';

    /** group => [settings key, config key] */
    protected const GROUPS = [
        self::TRANSFERS => ['whatsapp_group_transfers', 'whatsapp.providers.wakeel.group_id'],
        self::SIMS => ['whatsapp_group_sims', 'whatsapp.providers.wakeel.sim_group_id'],
    ];

    /** 120363431257235608@g.us (18 digits), or the older form 905321234567-1612345678@g.us (creator's number-time) */
    public const ID_PATTERN = '/^([0-9]{15,25}|[0-9]{8,15}-[0-9]{9,11})@g\.us$/';

    public const WAKEEL_SEND_URL = 'https://provider.wakeel.cc/api/v1/message/send';

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::GROUPS);
    }

    /** The group messages go to now ('' = none) */
    public static function id(string $group): string
    {
        return self::saved($group) ?: (string) config(self::GROUPS[$group][1]);
    }

    /** Where id() comes from: 'settings', 'env' or 'none' */
    public static function source(string $group): string
    {
        return match (true) {
            self::saved($group) !== '' => 'settings',
            (string) config(self::GROUPS[$group][1]) !== '' => 'env',
            default => 'none',
        };
    }

    public static function saved(string $group): string
    {
        return trim((string) Setting::where('key', self::GROUPS[$group][0])->value('value'));
    }

    /** As pasted: spaces removed; digits alone get "@g.us" */
    public static function normalize(?string $id): string
    {
        $id = strtolower((string) preg_replace('/\s+/u', '', (string) $id));

        return preg_match('/^[0-9]+(-[0-9]+)?$/', $id) ? $id . '@g.us' : $id;
    }

    public static function isValid(string $id): bool
    {
        return (bool) preg_match(self::ID_PATTERN, $id);
    }

    /** Saves the group ('' = back to the .env value); every change is logged with who made it */
    public static function save(string $group, string $id, User $by): void
    {
        $old = self::saved($group);
        if ($old === $id) {
            return;
        }

        $id === ''
            ? Setting::where('key', self::GROUPS[$group][0])->delete()
            : Setting::updateOrCreate(['key' => self::GROUPS[$group][0]], ['value' => $id]);

        Log::info("WhatsApp group [{$group}] changed by user {$by->id} ({$by->name}): [{$old}] → [{$id}]");
    }

    public static function hasApiKey(): bool
    {
        return (string) config('whatsapp.providers.wakeel.api_key') !== '';
    }

    /**
     * A message to the group, with Wakeel's own reason when it is refused
     * (e.g. "WhatsApp session is not connected" when the number's session dropped).
     *
     * @return array{ok: bool, error: ?string}
     */
    public static function sendTest(string $group, string $message): array
    {
        $id = self::id($group);
        if ($id === '' || !self::hasApiKey()) {
            return ['ok' => false, 'error' => null];
        }

        try {
            $response = Http::timeout(30)
                ->withToken((string) config('whatsapp.providers.wakeel.api_key'))
                ->post(self::WAKEEL_SEND_URL, ['phone' => $id, 'message' => $message]);
        } catch (\Throwable $e) {
            Log::warning("WhatsApp group [{$group}] test failed: " . $e->getMessage());

            return ['ok' => false, 'error' => $e->getMessage()];
        }

        if ($response->successful()) {
            return ['ok' => true, 'error' => null];
        }

        $reason = $response->json('error.message') ?? $response->json('message') ?? ('HTTP ' . $response->status());
        Log::warning("WhatsApp group [{$group}] test refused: " . $response->body());

        return ['ok' => false, 'error' => mb_substr((string) $reason, 0, 200)];
    }
}
