<?php

namespace App\Models;

use App\Support\AgencyPricing;
use App\Support\AgentWholesale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SimPackage extends Model
{
    use SoftDeletes;

    public const REGION_LOCAL = 'local';
    public const REGION_EUROPE = 'europe';
    public const REGIONS = [self::REGION_LOCAL, self::REGION_EUROPE];

    public const TYPE_PHYSICAL = 'physical';
    public const TYPE_ESIM = 'esim';
    public const TYPES = [self::TYPE_PHYSICAL, self::TYPE_ESIM];

    /**
     * Tabs on «اختر الباقة» and «إدارة الباقات»: one per region, and eSIM packages in their own tab
     * so they are never mixed with physical SIMs. Region tabs always show; an eSIM tab only when it has packages.
     */
    public const TABS = ['local', 'local_fast', 'local_esim', 'local_turkcell', 'local_vodafone', 'europe', 'europe_esim'];

    /** Categories of eSIM packages (their hint says the install link comes by SMS) */
    public const ESIM_TABS = ['local_esim', 'europe_esim'];

    /** eSIM categories loaded on «50» lines like the physical packages (owner, 2026-12-01): fixed 50, the customer types 8 digits */
    public const LINE_PREFIX_TABS = ['local_turkcell', 'local_vodafone'];

    /** Categories shown even with no package in them; the others appear once they have packages. */
    public const BASE_TABS = ['local', 'europe'];

    /** Colored labels an admin can put on a package card (texts: messages.sim_badge_*, colors: partials/package-badge) */
    public const BADGES = ['best_seller', 'best_value', 'new', 'offer', 'limited'];

    /** Physical (Tele CARD) line numbers always start with this; customers type only the 8 digits after it. */
    public const PHYSICAL_PHONE_PREFIX = '50';

    protected $fillable = [
        'region',
        'sim_type',
        'network_name',
        'data_gb',
        'validity_days',
        'price',
        'name_ar',
        'name_tr',
        'description_ar',
        'description_tr',
        'supplier_code',
        'api_operator',
        'api_tip',
        'api_code',
        'telekomtl_operator',
        'telekomtl_tip',
        'telekomtl_code',
        'preferred_supplier',
        'is_active',
        'sort_order',
        'badge',
        'is_fast',
        'is_offer',
        'wholesale_price',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'data_gb' => 'integer',
        'validity_days' => 'integer',
        'is_active' => 'boolean',
        'is_fast' => 'boolean',
        'is_offer' => 'boolean',
        'wholesale_price' => 'decimal:2',
        'sort_order' => 'integer',
    ];

    public function orders(): HasMany
    {
        return $this->hasMany(SimOrder::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Smallest package first, everywhere (owner, 2026-12-03): GB, then duration, then price.
     * «ترتيب العرض» (sort_order) only decides between packages of the same size and duration.
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('data_gb')->orderBy('validity_days')->orderBy('price')->orderBy('sort_order')->orderBy('id');
    }

    /** Arabic name for Arabic UI, Turkish name otherwise (tr / en). */
    public function getLocalizedNameAttribute(): string
    {
        return app()->getLocale() === 'ar' ? $this->name_ar : $this->name_tr;
    }

    public function getLocalizedDescriptionAttribute(): ?string
    {
        return app()->getLocale() === 'ar' ? $this->description_ar : $this->description_tr;
    }

    /**
     * What this buyer pays:
     *  - an agency's user: the price his agent set for him (his category, else the agency's general price) —
     *    otherwise our price below;
     *  - an agency's owner with a special wholesale price on this package («سعر الجملة للوكيل»): that price;
     *  - a wholesale account («حساب جملة»): the package's wholesale price when it has one (never more than the normal
     *    price); everyone else, and packages without one: the normal price.
     * With $fresh the agents' prices are read again (charging an order).
     */
    public function priceFor(?User $buyer, bool $fresh = false): float
    {
        if ($buyer && ($agencyPrice = AgencyPricing::priceFor($this, $buyer, $fresh)) !== null) {
            return $agencyPrice;
        }

        return $this->ourPriceFor($buyer, $fresh);
    }

    /** Our price for this account (special, wholesale or normal), whatever an agent set: what an agent pays us */
    public function ourPriceFor(?User $buyer, bool $fresh = false): float
    {
        $price = (float) $this->price;
        // The agent's own wholesale price, set for his agency only (never more than the normal price)
        if ($buyer && ($special = AgentWholesale::priceFor($this, $buyer, $fresh)) !== null) {
            return min($price, $special);
        }

        return $this->generalPriceFor($buyer);
    }

    /** Our price for this account without any agent's special price: the general wholesale price, or the normal one */
    public function generalPriceFor(?User $buyer): float
    {
        $price = (float) $this->price;
        if (!$buyer?->is_wholesale || $this->wholesale_price === null || (float) $this->wholesale_price <= 0) {
            return $price;
        }

        return min($price, (float) $this->wholesale_price);
    }

    /** True when this buyer gets our wholesale price on this package (never shown on an agent's own price) */
    public function isWholesaleFor(?User $buyer): bool
    {
        if ($buyer && AgencyPricing::priceFor($this, $buyer) !== null) {
            return false;
        }

        return $this->ourPriceFor($buyer) < (float) $this->price;
    }

    /**
     * The order number is a «50» line, typed as its last 8 digits: every physical package, and the Turkcell /
     * Vodafone eSIM packages. Every other eSIM takes the customer's full Turkish mobile 5XXXXXXXXX.
     */
    public function usesLinePrefix(): bool
    {
        return !$this->isEsim() || in_array($this->tabKey(), self::LINE_PREFIX_TABS, true);
    }

    public function isEsim(): bool
    {
        return $this->sim_type === self::TYPE_ESIM;
    }

    /**
     * "local", "local_fast" (⚡ HIZLI physical, own category), "local_esim", "europe", "europe_esim".
     * A package on offer (is_offer) stays in its category: the offer shows on its card, and «🎁 العروض» filters them.
     */
    public function tabKey(): string
    {
        if ($this->is_fast && !$this->isEsim() && $this->region === self::REGION_LOCAL) {
            return 'local_fast';
        }
        // Turkcell and Vodafone packages have their own category cards («تركسل», «فودافون»), however they were added
        if ($this->region === self::REGION_LOCAL && ($brand = $this->brandKey()) !== '') {
            return 'local_' . $brand;
        }

        return $this->region . ($this->isEsim() ? '_esim' : '');
    }

    /** Words that make a Turkey package a Turkcell / Vodafone one (network, linked product or name) */
    public const BRAND_WORDS = [
        'turkcell' => ['turkcell', 'تركسل'],
        'vodafone' => ['vodafone', 'فودافون', 'vdf'],
    ];

    /**
     * «turkcell» / «vodafone» when this package belongs to that network: its network name, the telekomtl product it
     * is linked to, or its name says so; '' otherwise. (Owner, 2026-12-03: Vodafone packages added by hand, physical or
     * with another network name, sat in the Türk Telekom card.)
     */
    public function brandKey(): string
    {
        $product = $this->telekomtl_code ? static::findSupplierProduct('telekomtl', $this->telekomtl_tip, $this->telekomtl_code) : null;
        $haystacks = [
            static::networkKey($this->network_name),
            static::networkKey($product['network'] ?? ''),
            mb_strtolower((string) $this->name_ar),
            mb_strtolower((string) $this->name_tr),
        ];

        foreach (self::BRAND_WORDS as $brand => $words) {
            foreach ($haystacks as $haystack) {
                foreach ($words as $word) {
                    if ($haystack !== '' && str_contains($haystack, $word)) {
                        return $brand;
                    }
                }
            }
        }

        return '';
    }

    /**
     * Colors of the package card and of the SIM drawn on it (partials/package-card), so packages that look alike
     * stay apart: local (Tele CARD line, red) · fast (orange) · local_esim (Tele CARD eSIM, violet)
     * · tt_esim (Türk Telekom eSIM, cyan) · turkcell_esim (navy with yellow) · vodafone_esim (wine red)
     * · esim_other (any other Turkish eSIM network, green)
     * · europe (blue) · europe_esim (indigo).
     */
    public function cardTheme(): string
    {
        if ($this->is_fast && !$this->isEsim()) {
            return 'fast';
        }
        if ($this->region === self::REGION_EUROPE) {
            return $this->isEsim() ? 'europe_esim' : 'europe';
        }
        if (($brand = $this->brandKey()) !== '') {
            return $brand . '_esim'; // Turkcell / Vodafone colors, physical or eSIM
        }
        if (!$this->isEsim()) {
            return 'local';
        }

        return match (static::networkKey($this->network_name)) {
            '', 'telecard' => 'local_esim',
            'turktelekom' => 'tt_esim',
            'turkcell' => 'turkcell_esim',
            'vodafone' => 'vodafone_esim',
            default => 'esim_other',
        };
    }

    /**
     * @param  \Illuminate\Support\Collection  $packagesByTab  packages grouped by tabKey()
     * @return string[]
     */
    public static function visibleTabs(\Illuminate\Support\Collection $packagesByTab): array
    {
        return array_values(array_filter(
            self::TABS,
            fn (string $tab) => in_array($tab, self::BASE_TABS, true) || $packagesByTab->has($tab)
        ));
    }

    /** "Tele CARD" → "telecard", "Türk Telekom" → "turktelekom", "Turkcell" → "turkcell" (spaces, case and ü ignored) */
    public static function networkKey(?string $network): string
    {
        return str_replace([' ', 'ü'], ['', 'u'], mb_strtolower(trim((string) $network)));
    }

    public static function tabIsEsim(string $tab): bool
    {
        return in_array($tab, self::ESIM_TABS, true);
    }

    public static function tabFlag(string $tab): string
    {
        return str_starts_with($tab, self::REGION_EUROPE) ? '🇪🇺' : '🇹🇷';
    }

    /** Product key columns (operator, tip, code) per supplier: api_* is kontor86's. */
    public const API_KEY_COLUMNS = [
        'kontor86' => ['api_operator', 'api_tip', 'api_code'],
        'telekomtl' => ['telekomtl_operator', 'telekomtl_tip', 'telekomtl_code'],
    ];

    /** @return array{0: string, 1: string, 2: string}|null operator, tip, code at this supplier (all three set) */
    public function productKey(string $supplier): ?array
    {
        $columns = self::API_KEY_COLUMNS[$supplier] ?? null;
        if ($columns === null) {
            return null;
        }

        $key = array_map(fn (string $column) => (string) $this->{$column}, $columns);

        return in_array('', array_map('trim', $key), true) ? null : $key;
    }

    public function isApiReadyFor(string $supplier): bool
    {
        return $this->productKey($supplier) !== null;
    }

    /** Can be sent automatically to at least one supplier (a complete product key there). */
    public function isApiReady(): bool
    {
        foreach (array_keys(self::API_KEY_COLUMNS) as $supplier) {
            if ($this->isApiReadyFor($supplier)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Products a supplier lists in its panel (config/sim_supplier_products.php), each
     * ['code', 'operator', 'tip', 'name', 'cost', 'group'].
     */
    public static function supplierProducts(string $supplier): array
    {
        return config("sim_supplier_products.{$supplier}", []);
    }

    /** The listed product with this key at the supplier (code + tip, letters case-insensitive), or null. */
    public static function findSupplierProduct(string $supplier, ?string $tip, ?string $code): ?array
    {
        foreach (static::supplierProducts($supplier) as $product) {
            if ((string) $product['code'] === trim((string) $code) && strcasecmp($product['tip'], trim((string) $tip)) === 0) {
                return $product;
            }
        }

        return null;
    }

    /**
     * The network this package is matched on. Europe: any. Physical Turkey: the listed physical network it names
     * (OnlineKart, BimCell, PttCell…), otherwise Tele CARD (our physical flow is always a Tele CARD "50" line).
     * eSIM Turkey: the listed eSIM network it names, otherwise none (ambiguous, no automatic link).
     */
    protected function matchNetwork(): ?string
    {
        if ($this->region === self::REGION_EUROPE) {
            return null;
        }

        $named = mb_strtolower(trim((string) $this->network_name));
        foreach (array_keys(self::API_KEY_COLUMNS) as $supplier) {
            foreach (static::supplierProducts($supplier) as $product) {
                if (($product['sim'] ?? null) === $this->sim_type && mb_strtolower($product['network'] ?? '') === $named) {
                    return $product['network'];
                }
            }
        }

        return $this->sim_type === self::TYPE_PHYSICAL ? 'Tele CARD' : '';
    }

    /** Products at a supplier with exactly this package's specs (region, SIM type, network, GB, days). */
    public function matchingProducts(string $supplier): array
    {
        $network = $this->matchNetwork();
        if ($network === '') {
            return [];
        }

        // A physical Tele CARD line also takes the products marked tele_card_lines (Türk Telekom at telekomtl),
        // a Tele CARD eSIM the ones marked tele_card_esim (OnlineKart eSIM at telekomtl)
        $teleCardLine = $this->region === self::REGION_LOCAL && $this->sim_type === self::TYPE_PHYSICAL && $network === 'Tele CARD';
        $teleCardEsim = $this->region === self::REGION_LOCAL && $this->sim_type === self::TYPE_ESIM && $network === 'Tele CARD';

        return array_values(array_filter(static::supplierProducts($supplier), fn (array $product) =>
            ($product['region'] ?? null) === $this->region
            && (
                (($product['sim'] ?? null) === $this->sim_type && ($network === null || ($product['network'] ?? null) === $network))
                || ($teleCardLine && !empty($product['tele_card_lines']))
                || ($teleCardEsim && !empty($product['tele_card_esim']))
            )
            // «⚡ سريع · Hızlı» packages take only HIZLI products, and the others never do
            && !empty($product['fast']) === (bool) $this->is_fast
            && ($product['days'] ?? null) !== null && (int) $product['days'] === (int) $this->validity_days
            && ($product['gb'] ?? null) !== null && (float) $product['gb'] === (float) $this->data_gb));
    }

    /**
     * Adds the key of each given supplier this package has no key at yet, when exactly one product there has
     * the same specs. Existing keys are never changed.
     *
     * @param  string[]  $suppliers
     * @return array<string, array> what was added, supplier => product
     */
    public function linkMissingSuppliers(array $suppliers): array
    {
        $added = [];
        foreach ($suppliers as $supplier) {
            if (!isset(self::API_KEY_COLUMNS[$supplier]) || $this->isApiReadyFor($supplier)) {
                continue;
            }
            $matches = $this->matchingProducts($supplier);
            if (count($matches) !== 1) {
                continue;
            }
            [$operatorColumn, $tipColumn, $codeColumn] = self::API_KEY_COLUMNS[$supplier];
            $this->{$operatorColumn} = $matches[0]['operator'];
            $this->{$tipColumn} = $matches[0]['tip'];
            $this->{$codeColumn} = (string) $matches[0]['code'];
            $added[$supplier] = $matches[0];
        }
        if ($added) {
            $this->save();
        }

        return $added;
    }

    /**
     * For a package linked to no supplier: the single product with the same specs at each supplier that has one.
     *
     * @return array<string, array> supplier => product
     */
    public function suggestedLinks(): array
    {
        if ($this->isApiReady()) {
            return [];
        }

        $links = [];
        foreach (array_keys(self::API_KEY_COLUMNS) as $supplier) {
            $matches = $this->matchingProducts($supplier);
            if (count($matches) === 1) {
                $links[$supplier] = $matches[0];
            }
        }

        return $links;
    }

    /**
     * Links an unlinked package to its matching products (suggestedLinks). With several suppliers the cheaper
     * one becomes the preferred supplier (unless one is already set).
     *
     * @return array<string, array> what was linked, supplier => product
     */
    public function applySuggestedLinks(): array
    {
        $links = $this->suggestedLinks();
        if ($links === []) {
            return [];
        }

        foreach ($links as $supplier => $product) {
            [$operatorColumn, $tipColumn, $codeColumn] = self::API_KEY_COLUMNS[$supplier];
            $this->{$operatorColumn} = $product['operator'];
            $this->{$tipColumn} = $product['tip'];
            $this->{$codeColumn} = (string) $product['code'];
        }
        if (count($links) > 1 && blank($this->preferred_supplier)) {
            $this->preferred_supplier = collect($links)->sortBy('cost')->keys()->first();
        }
        $this->save();

        return $links;
    }

    /** The supplier's listed cost for this package's key there (null = no key, or not in the list). */
    public function listedCost(string $supplier): ?float
    {
        $key = $this->productKey($supplier);

        return $key ? (static::findSupplierProduct($supplier, $key[1], $key[2])['cost'] ?? null) : null;
    }

    /** The supplier refused this key ("Aktif Kontor …"): stop trying it there until an admin re-enters it. */
    public function clearProductKey(string $supplier): void
    {
        $this->update(array_fill_keys(self::API_KEY_COLUMNS[$supplier] ?? [], null));
    }

    /** "30 يوم", "6 أشهر" / "30 Gün", "6 Ay" (whole months when longer than 30 days) */
    public function durationLabel(): string
    {
        $days = (int) $this->validity_days;

        if ($days > 30 && $days % 30 === 0) {
            $months = intdiv($days, 30);
            $key = match (true) {
                $months === 2 => 'sim_duration_two_months',
                $months <= 10 => 'sim_duration_months_few',
                default => 'sim_duration_months_many',
            };

            return __("messages.{$key}", ['count' => $months]);
        }

        return __('messages.sim_duration_days', ['count' => $days]);
    }

    /** 1100 → "1,100", 299.5 → "299.50" */
    public static function formatPrice(float|string|null $amount): string
    {
        $amount = (float) $amount;

        return number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2);
    }

    /**
     * Default AR/TR names built from the package attributes,
     * used when the admin leaves the name fields empty.
     *
     * @return array{name_ar: string, name_tr: string}
     */
    public static function generateNames(string $region, string $simType, int $dataGb, int $validityDays, bool $fast = false): array
    {
        $isEurope = $region === self::REGION_EUROPE;
        $isEsim = $simType === self::TYPE_ESIM;

        // Turkey lines are «ترك تلكوم» (owner, 2026-12-02); fast and eSIM packages keep «تركيا»
        $isTurkTelekomLine = !$isEurope && !$isEsim && !$fast;

        return [
            'name_ar' => sprintf(
                'باقة %s%s %d جيجا - %d يوم (%s)',
                $isEurope ? 'أوروبا' : ($isTurkTelekomLine ? 'ترك تلكوم' : 'تركيا'),
                $fast ? ' سريعة' : '',
                $dataGb,
                $validityDays,
                $isEsim ? 'eSIM' : 'فيزيائية'
            ),
            'name_tr' => sprintf(
                '%s%s %d GB - %d Gün (%s)',
                $isEurope ? 'Avrupa' : ($isTurkTelekomLine ? 'Türk Telekom' : 'Türkiye'),
                $fast ? ' Hızlı' : '',
                $dataGb,
                $validityDays,
                $isEsim ? 'E-SIM' : 'Fiziksel'
            ),
        ];
    }
}
