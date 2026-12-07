<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * The Telegram webhook takes «✅ قبول / ❌ رفض» on transfers, so only Telegram itself may call it (2026-12-07: anyone
 * could post a fake button press before). The webhook is registered with a secret Telegram sends back on every update
 * (X-Telegram-Bot-Api-Secret-Token); any request without it is refused, from the first deploy (Telegram was stopped
 * anyway; the bot answers again only after a Super Admin opens /setup-telegram-webhook).
 * The secret comes from APP_KEY and the bot token: nothing new in .env, and a new token gives a new secret.
 */
final class TelegramWebhookGuard
{
    public static function secret(): string
    {
        return hash_hmac('sha256', 'telegram-webhook|' . config('services.telegram.bot_token'), (string) config('app.key'));
    }

    public static function accepts(Request $request): bool
    {
        $sent = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        return $sent !== '' && hash_equals(self::secret(), $sent);
    }

    /** setWebhook with the secret, so the real Telegram gets through again */
    public static function register(string $url): array
    {
        $token = (string) config('services.telegram.bot_token');
        if ($token === '') {
            return ['ok' => false, 'description' => 'TELEGRAM_BOT_TOKEN is missing in .env'];
        }

        $response = Http::asForm()->timeout(20)->post("https://api.telegram.org/bot{$token}/setWebhook", [
            'url' => $url,
            'secret_token' => self::secret(),
            'allowed_updates' => json_encode(['message', 'callback_query']),
        ]);

        $ok = $response->json('ok') === true;

        return ['ok' => $ok, 'description' => (string) $response->json('description'), 'webhook_url' => $url, 'secured' => $ok];
    }
}
