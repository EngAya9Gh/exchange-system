<?php

namespace App\Livewire\Admin;

use App\Models\Agency;
use App\Models\AgencyWholesalePrice;
use App\Models\SimPackage;
use App\Support\AgentWholesale;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «سعر الجملة للوكيل» in «الوكالات» (owner's request, 2026-12-05): what one agent pays us per package. The general
 * wholesale price («إدارة الباقات والأسعار» ← «سعر الجملة») is the default for every agent; a price typed here is
 * for this agency's owner only, instead of it (an empty box = the general one). See AgentWholesale.
 */
class AgentWholesalePrices extends Component
{
    #[Locked]
    public int $agencyId;

    /** package id => typed special price ('' = the general one) */
    public array $prices = [];

    public $fillAmount = '';

    /** Changes when the prices are reloaded or filled, so every row starts again from the new value */
    public int $version = 0;

    public function mount(int $agencyId): void
    {
        $this->agencyId = $agencyId;
        $this->agency();
        $this->loadPrices();
    }

    /** Our admin only (manage_users): never the agent himself */
    protected function agency(): Agency
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('manage_users') || $user->hasRole('Super Admin')), 403);

        return Agency::findOrFail($this->agencyId);
    }

    protected function loadPrices(): void
    {
        $this->prices = collect(AgentWholesale::pricesOfAgency($this->agencyId))
            ->mapWithKeys(fn (float $price, $packageId) => [(string) $packageId => static::plain($price)])
            ->all();
        $this->version++;
    }

    /** 140.00 → "140", 99.50 → "99.5" */
    protected static function plain(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }

    /** The package's general wholesale price (its normal price when it has none) */
    protected static function generalWholesale(SimPackage $package): float
    {
        $price = (float) $package->price;
        $wholesale = (float) $package->wholesale_price;

        return $wholesale > 0 ? min($price, $wholesale) : $price;
    }

    /** Every package: the general wholesale price minus an amount (not saved until «حفظ») */
    public function fillFromGeneral(): void
    {
        $this->agency();
        $this->validate(['fillAmount' => ['required', 'numeric', 'min:0', 'max:100000']]);
        foreach (SimPackage::active()->get() as $package) {
            $price = static::generalWholesale($package) - (float) $this->fillAmount;
            if ($price > 0) {
                $this->prices[(string) $package->id] = static::plain($price);
            }
        }
        $this->version++;
        session()->flash('agent_wholesale_info', __('messages.agency_wholesale_filled'));
    }

    public function clearPrices(): void
    {
        $this->agency();
        $this->prices = [];
        $this->version++;
    }

    /** «تحويل لجملة» for the agent: what he pays on the packages without a special price */
    public function toggleOwnerWholesale(): void
    {
        $owner = $this->agency()->owner;
        abort_unless($owner, 404);
        $owner->update(['is_wholesale' => !$owner->is_wholesale]);
    }

    public function savePrices(): void
    {
        $agency = $this->agency();
        $packages = SimPackage::get(['id', 'price'])->keyBy('id');

        // Only real packages; "1.234,5" style commas read as a decimal point
        $clean = [];
        foreach ($this->prices as $packageId => $value) {
            $package = $packages->get((int) $packageId);
            if (!$package) {
                continue;
            }
            $value = str_replace(',', '.', trim((string) $value));
            $clean[$package->id] = $value;
            if ($value === '') {
                continue;
            }
            if (!is_numeric($value) || (float) $value <= 0 || (float) $value > 1000000) {
                $this->addError('prices.' . $packageId, __('messages.agency_prices_invalid'));
            } elseif ((float) $value > (float) $package->price) {
                $this->addError('prices.' . $packageId, __('messages.agency_wholesale_above_normal'));
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        DB::transaction(function () use ($agency, $clean) {
            AgencyWholesalePrice::where('agency_id', $agency->id)
                ->whereNotIn('sim_package_id', array_keys(array_filter($clean, fn ($v) => $v !== '')))
                ->delete();
            foreach ($clean as $packageId => $value) {
                if ($value !== '') {
                    AgencyWholesalePrice::updateOrCreate(
                        ['agency_id' => $agency->id, 'sim_package_id' => $packageId],
                        ['price' => round((float) $value, 2)]
                    );
                }
            }
        });
        AgentWholesale::forget();

        $this->loadPrices();
        session()->flash('agent_wholesale_success', __('messages.agency_wholesale_saved'));
    }

    public function render()
    {
        $agency = $this->agency();
        $owner = $agency->owner;

        // Our tabs' order (Türk Telekom, ⚡, eSIM …), smallest package first
        $packages = SimPackage::active()->ordered()->get();
        $groups = collect(SimPackage::TABS)
            ->mapWithKeys(fn ($tab) => [$tab => $packages->filter(fn (SimPackage $p) => $p->tabKey() === $tab)->values()])
            ->filter(fn ($group) => $group->isNotEmpty());

        $rows = $packages->mapWithKeys(fn (SimPackage $p) => [$p->id => [
            'normal' => (float) $p->price,
            'general' => (float) $p->wholesale_price > 0 ? static::generalWholesale($p) : null,
            // What he pays when the box is empty: the general wholesale price for a «حساب جملة», else the normal one
            'default' => $owner ? $p->generalPriceFor($owner) : static::generalWholesale($p),
            // The cheapest linked supplier's listed cost (a special price below it loses money on every order)
            'supplierCost' => collect(array_keys(SimPackage::API_KEY_COLUMNS))
                ->map(fn (string $supplier) => $p->listedCost($supplier))->filter()->min(),
        ]]);

        return view('livewire.admin.agent-wholesale-prices', [
            'agency' => $agency,
            'owner' => $owner,
            'groups' => $groups,
            'rows' => $rows,
        ]);
    }
}
