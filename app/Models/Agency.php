<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A wholesaler's brand («وكالة»): his users see his name, logo and WhatsApp number instead of ours.
 * Prices, balances and orders stay ours. Entry link: /a/{slug}.
 */
class Agency extends Model
{
    protected $fillable = ['name', 'slug', 'owner_user_id', 'whatsapp', 'logo_path', 'color', 'payment_methods', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'payment_methods' => 'array'];

    /** Colors offered in «إعدادات الوكالة» (any other color can be picked too); the first is ours */
    public const PRESET_COLORS = ['#dc2626', '#e11d48', '#db2777', '#9333ea', '#4f46e5', '#2563eb', '#0284c7', '#0d9488', '#059669', '#16a34a', '#ca8a04', '#ea580c', '#334155'];

    /** Shades the site uses for the brand color (primary-50 … primary-900): white / black mixed into it */
    protected const SHADES = [50 => 0.94, 100 => 0.86, 500 => 0.12, 600 => 0.0, 700 => -0.16, 800 => -0.32, 900 => -0.46];

    /** At most this many payment methods per agency */
    public const MAX_PAYMENT_METHODS = 6;

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** The wholesaler who owns the agency and manages its users («إدارة مستخدميني») */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** The agency's users, without its owner */
    public function members(): HasMany
    {
        return $this->users()->when($this->owner_user_id, fn ($q) => $q->where('id', '!=', $this->owner_user_id));
    }

    /**
     * Said to a user of a disabled agency (or one disabled by its owner): who to contact, never «موقوف».
     * "هذا الحساب غير متاح حالياً. للاستفسار يُرجى التواصل مع محمد للاتصالات على +905551112233."
     */
    public function unavailableMessage(): string
    {
        return __('messages.agency_account_unavailable', ['agency' => $this->name, 'phone' => '+' . $this->whatsapp]);
    }

    /** "+90 539 206 54 97", "0539…" → "905392065497" (wa.me format); null when empty */
    public static function normalizeWhatsapp(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        $digits = preg_replace('/^00/', '', $digits);
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = '9' . $digits;       // 05XXXXXXXXX → 905XXXXXXXXX
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            $digits = '90' . $digits;      // 5XXXXXXXXX → 905XXXXXXXXX
        }

        return $digits !== '' ? $digits : null;
    }

    public function link(): string
    {
        return url('/a/' . $this->slug);
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? asset($this->logo_path) : null;
    }

    /** "#AbC" / "abcdef" → "#aabbcc"; null when not a color */
    public static function normalizeColor(?string $color): ?string
    {
        $hex = strtolower(ltrim(trim((string) $color), '#'));
        if (preg_match('/^[0-9a-f]{3}$/', $hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }

        return preg_match('/^[0-9a-f]{6}$/', $hex) ? '#' . $hex : null;
    }

    /**
     * The agency's color as the site's brand shades, "r g b" each (for rgb(var(--brand-600) / alpha)).
     * Empty when the agency keeps our colors.
     *
     * @return array<int, string>
     */
    public function palette(): array
    {
        $color = static::normalizeColor($this->color);
        if (!$color) {
            return [];
        }
        $rgb = array_map('hexdec', str_split(substr($color, 1), 2));

        $shades = [];
        foreach (self::SHADES as $shade => $mix) {
            $target = $mix >= 0 ? 255 : 0;
            $weight = abs($mix);
            $shades[$shade] = implode(' ', array_map(fn ($c) => (int) round($c + ($target - $c) * $weight), $rgb));
        }

        return $shades;
    }

    /**
     * How the agency's users pay it (shown in «إضافة رصيد» instead of our accounts).
     *
     * @return array<int, array{name: string, details: string}>
     */
    public function paymentMethods(): array
    {
        return collect($this->payment_methods ?? [])
            ->map(fn ($m) => ['name' => trim((string) ($m['name'] ?? '')), 'details' => trim((string) ($m['details'] ?? ''))])
            ->filter(fn ($m) => $m['name'] !== '')
            ->take(self::MAX_PAYMENT_METHODS)
            ->values()
            ->all();
    }
}
