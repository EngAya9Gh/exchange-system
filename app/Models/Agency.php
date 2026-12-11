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

    /** Shades the site uses for a brand color (primary-50 … primary-950): white (+) / black (−) mixed into it */
    protected const SHADES = [50 => 0.94, 100 => 0.86, 200 => 0.72, 300 => 0.52, 400 => 0.3, 500 => 0.12, 600 => 0.0, 700 => -0.16, 800 => -0.32, 900 => -0.46, 950 => -0.66];

    /** The second brand tone (accent-*, gradient ends) is the agency's color this much deeper */
    protected const ACCENT_DEPTH = 0.22;

    /** At most this many payment methods per agency */
    public const MAX_PAYMENT_METHODS = 6;

    /** Ready-made payment methods (name + logo); the agent adds only his own account details */
    public const PAYMENT_PRESETS = [
        'sham' => ['name' => 'شام كاش', 'logo' => 'sham.jpg'],
        'uption' => ['name' => 'بنك ايش', 'logo' => 'uption.png'],
        'twasul' => ['name' => 'تواصل', 'logo' => 'twasul.jpeg'],
        'orbit' => ['name' => 'أوربت للاعتمادات المالية', 'logo' => 'orbit.png'],
    ];

    protected static function booted(): void
    {
        // A new owner pays the agency's special wholesale prices from now on
        static::saved(fn() => \App\Support\AgentWholesale::forget());
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** What its owner pays us instead of the general wholesale price, per package («سعر الجملة للوكيل») */
    public function wholesalePrices(): HasMany
    {
        return $this->hasMany(AgencyWholesalePrice::class);
    }

    /** The wholesaler who owns the agency and manages its users («إدارة مستخدميني») */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** The agency's users, without its owner */
    public function members(): HasMany
    {
        return $this->users()->when($this->owner_user_id, fn($q) => $q->where('id', '!=', $this->owner_user_id));
    }

    /**
     * Said to a user of a disabled agency (or one disabled by its owner): who to contact, never «موقوف».
     * "هذا الحساب غير متاح حالياً. للاستفسار يُرجى التواصل مع محمد للاتصالات على +905551112233."
     */
    public function unavailableMessage(): string
    {
        return __('messages.agency_account_unavailable', ['agency' => $this->name, 'phone' => '+' . $this->whatsapp]);
    }

    /** "+30 694 523 2316" → "306945232316", "+90 539 206 54 97" / "0539…" → "905392065497" (wa.me format: digits only); null when empty */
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

    /** Served by the agency.logo route (no public/storage link needed); ?v= refreshes browsers after a change */
    public function logoUrl(): ?string
    {
        return $this->logo_path && $this->id
            ? route('agency.logo', ['agency' => $this->id, 'v' => $this->updated_at?->timestamp])
            : null;
    }

    /**
     * The icon of the agency's tab, home-screen shortcut and installed app: its logo, or a neutral SIM icon when it
     * has none — never ours (a phone that installed the app with our logo kept showing it on the opening screen).
     */
    public function iconUrl(): string
    {
        return $this->logoUrl() ?? asset('agency-icon.png');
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
        $rgb = static::rgbOf($this->color);

        return $rgb ? static::shades($rgb) : [];
    }

    /** The second brand tone: the agency's color made deeper (empty = ours) */
    public function accentPalette(): array
    {
        $rgb = static::rgbOf($this->color);

        return $rgb ? static::shades(array_map(fn($c) => $c * (1 - self::ACCENT_DEPTH), $rgb)) : [];
    }

    /** "--brand-50:…;--accent-50:…" for :root, so every primary-* / accent-* class takes the agency's color */
    public function cssVariables(): string
    {
        $vars = [];
        foreach (['brand' => $this->palette(), 'accent' => $this->accentPalette()] as $name => $shades) {
            foreach ($shades as $shade => $rgb) {
                $vars[] = "--{$name}-{$shade}:{$rgb}";
            }
        }

        return implode(';', $vars);
    }

    /** @return array{0: int, 1: int, 2: int}|null */
    protected static function rgbOf(?string $color): ?array
    {
        $color = static::normalizeColor($color);

        return $color ? array_map('hexdec', str_split(substr($color, 1), 2)) : null;
    }

    /** @return array<int, string> shade => "r g b" */
    protected static function shades(array $rgb): array
    {
        $shades = [];
        foreach (self::SHADES as $shade => $mix) {
            $target = $mix >= 0 ? 255 : 0;
            $weight = abs($mix);
            $shades[$shade] = implode(' ', array_map(fn($c) => (int) round($c + ($target - $c) * $weight), $rgb));
        }

        return $shades;
    }

    /**
     * How the agency's users pay it (shown in «إضافة رصيد» instead of our accounts).
     *
     * @return array<int, array{name: string, details: string, logo: ?string}>
     */
    public function paymentMethods(): array
    {
        return collect($this->payment_methods ?? [])
            ->map(fn($m) => static::cleanPaymentMethod((array) $m))
            ->filter(fn($m) => $m['name'] !== '')
            ->take(self::MAX_PAYMENT_METHODS)
            ->values()
            ->all();
    }

    /** @return array{name: string, details: string, logo: ?string} (a logo only from the ready-made ones) */
    public static function cleanPaymentMethod(array $method): array
    {
        $logo = $method['logo'] ?? null;

        return [
            'name' => trim((string) ($method['name'] ?? '')),
            'details' => trim((string) ($method['details'] ?? '')),
            'logo' => in_array($logo, array_column(self::PAYMENT_PRESETS, 'logo'), true) ? $logo : null,
        ];
    }
}
