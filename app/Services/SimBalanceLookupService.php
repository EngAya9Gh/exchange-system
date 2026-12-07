<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * «تفقد رصيد باقتك» (public page): our server asks the supplier for a SIM's remaining data and days and keeps only
 * four values. The page used to embed the supplier's own query page, so anyone saw its address in the page and in the
 * browser's Network tab (owner, 2026-12-07: «كيف المبرمج استطاع كشفها… هل من network؟»). Nothing else of the answer
 * (its wording, its fields, its address) ever reaches the visitor.
 */
class SimBalanceLookupService
{
    /** Lookups one connection may make per minute (the supplier is asked through our server) */
    public const PER_MINUTE = 8;

    /**
     * @return array{ok: true, package: string, total_mb: float, remaining_mb: float, days: int}|array{ok: false, error: 'not_found'|'unavailable'}
     */
    public function lookup(string $code): array
    {
        try {
            $response = Http::timeout(15)->acceptJson()->get((string) config('services.sim.balance_api_url'), ['lookup' => $code]);
        } catch (\Throwable $e) {
            Log::warning('SIM balance lookup: no answer — ' . $e->getMessage());

            return ['ok' => false, 'error' => 'unavailable'];
        }

        $usage = $response->json('usage');
        if ($response->successful() && $response->json('status') === 'OK' && is_array($usage)) {
            return [
                'ok' => true,
                'package' => mb_substr(trim(strip_tags((string) ($usage['packageName'] ?? ''))), 0, 120),
                'total_mb' => max(0.0, (float) ($usage['totalDataMB'] ?? 0)),
                'remaining_mb' => max(0.0, (float) ($usage['remainingDataMB'] ?? 0)),
                'days' => max(0, (int) ($usage['daysRemaining'] ?? 0)),
            ];
        }

        // 404 «Siparis bulunamadi»: no package with that code
        if (in_array($response->status(), [400, 404], true)) {
            return ['ok' => false, 'error' => 'not_found'];
        }

        Log::warning('SIM balance lookup: unexpected answer', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 300)]);

        return ['ok' => false, 'error' => 'unavailable'];
    }

    /** 20480 → "20 GB", 512 → "512 MB" */
    public static function formatData(float $mb): string
    {
        if ($mb >= 1024) {
            $gb = round($mb / 1024, 1);

            return rtrim(rtrim(number_format($gb, 1, '.', ''), '0'), '.') . ' GB';
        }

        return (int) round($mb) . ' MB';
    }
}
