<?php

namespace App\Livewire\Agency;

use App\Models\Agency;
use App\Models\AgencyPackagePrice;
use App\Models\AgencyPriceLevel;
use App\Models\SimPackage;
use App\Models\User;
use App\Support\AgencyPricing;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «الأسعار»: the agent's own package prices for his users (owner's request, 2026-12-05). He sees our price and his
 * cost (what he pays us), types his price, and keeps the difference on each order (see AgencyPricing).
 * Price categories («فئات»): the general prices for all his users, plus any category he adds for some of them
 * (e.g. a customer who buys a lot) with its own prices.
 * Used in «لوحة الوكالة» by the agent, and in «الوكالات» by our admin for an agent who cannot set them himself.
 */
class PriceList extends Component
{
    public const MAX_LEVELS = 20;

    #[Locked]
    public int $agencyId;

    #[Locked]
    public ?int $levelId = null;

    /** package id => typed price ('' = none: the general price, then ours) */
    public array $prices = [];

    public string $newLevelName = '';
    public string $levelName = '';

    public $fillAmount = '';
    public string $fillMode = 'amount';

    /** Changes when the prices are reloaded or filled, so every row starts again from the new value */
    public int $version = 0;

    public function mount(int $agencyId): void
    {
        $this->agencyId = $agencyId;
        $agency = $this->agency();
        $this->levelId = AgencyPricing::defaultLevel($agency)->id;
        $this->loadPrices();
    }

    /** The agency's owner, or our admin (manage_users) */
    protected function agency(): Agency
    {
        $agency = Agency::findOrFail($this->agencyId);
        $user = auth()->user();
        abort_unless($user && (
            (int) $agency->owner_user_id === (int) $user->id
            || $user->can('manage_users')
            || $user->hasRole('Super Admin')
        ), 403);

        return $agency;
    }

    protected function level(?int $id = null): AgencyPriceLevel
    {
        return AgencyPriceLevel::where('agency_id', $this->agency()->id)->findOrFail($id ?? $this->levelId);
    }

    protected function loadPrices(): void
    {
        $this->prices = AgencyPackagePrice::where('agency_price_level_id', $this->levelId)
            ->pluck('price', 'sim_package_id')
            ->map(fn ($price) => static::plain((float) $price))
            ->mapWithKeys(fn ($price, $packageId) => [(string) $packageId => $price])
            ->all();
        $this->levelName = $this->level()->is_default ? '' : $this->level()->name;
        $this->version++;
    }

    /** 140.00 → "140", 99.50 → "99.5" */
    protected static function plain(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }

    public function selectLevel(int $id): void
    {
        $this->levelId = $this->level($id)->id;
        $this->resetValidation();
        $this->fillAmount = '';
        $this->loadPrices();
    }

    public function createLevel(): void
    {
        $agency = $this->agency();
        $this->newLevelName = trim($this->newLevelName);
        $this->validate([
            'newLevelName' => ['required', 'string', 'max:60'],
        ], ['newLevelName.required' => __('messages.agency_prices_level_name_required')]);

        $levels = AgencyPriceLevel::where('agency_id', $agency->id);
        if ((clone $levels)->where('name', $this->newLevelName)->exists()) {
            $this->addError('newLevelName', __('messages.agency_prices_level_name_taken'));
            return;
        }
        if ((clone $levels)->where('is_default', false)->count() >= self::MAX_LEVELS) {
            $this->addError('newLevelName', __('messages.agency_prices_level_limit', ['max' => self::MAX_LEVELS]));
            return;
        }

        $level = AgencyPriceLevel::create(['agency_id' => $agency->id, 'name' => $this->newLevelName, 'is_default' => false]);
        $this->newLevelName = '';
        $this->selectLevel($level->id);
    }

    public function renameLevel(): void
    {
        $level = $this->level();
        abort_if($level->is_default, 403);
        $this->levelName = trim($this->levelName);
        $this->validate(['levelName' => ['required', 'string', 'max:60']], ['levelName.required' => __('messages.agency_prices_level_name_required')]);
        if (AgencyPriceLevel::where('agency_id', $level->agency_id)->where('name', $this->levelName)->whereKeyNot($level->id)->exists()) {
            $this->addError('levelName', __('messages.agency_prices_level_name_taken'));
            return;
        }
        $level->update(['name' => $this->levelName]);
    }

    /** Its users go back to the general prices (AgencyPriceLevel::booted) */
    public function deleteLevel(): void
    {
        $level = $this->level();
        abort_if($level->is_default, 403);
        $level->delete();
        $this->selectLevel(AgencyPricing::defaultLevel($this->agency())->id);
    }

    /** Puts one of the agency's users in the category shown, or back to the general prices */
    public function toggleMember(int $userId): void
    {
        $level = $this->level();
        abort_if($level->is_default, 403);
        $agency = $this->agency();
        $member = User::where('agency_id', $agency->id)->whereKeyNot((int) $agency->owner_user_id)->findOrFail($userId);
        $member->forceFill([
            'agency_price_level_id' => (int) $member->agency_price_level_id === $level->id ? null : $level->id,
        ])->save();
    }

    /** Every package: the agent's cost plus an amount or a percentage (not saved until «حفظ الأسعار») */
    public function fillFromCost(): void
    {
        $this->validate(['fillAmount' => ['required', 'numeric', 'min:0', 'max:100000'], 'fillMode' => ['in:amount,percent']]);
        $owner = $this->agency()->owner;
        foreach (SimPackage::active()->get() as $package) {
            $cost = $package->ourPriceFor($owner);
            $price = $this->fillMode === 'percent'
                ? round($cost * (1 + (float) $this->fillAmount / 100))
                : $cost + (float) $this->fillAmount;
            $this->prices[(string) $package->id] = static::plain($price);
        }
        $this->version++;
        session()->flash('agency_prices_info', __('messages.agency_prices_filled'));
    }

    public function clearPrices(): void
    {
        $this->level();
        $this->prices = [];
        $this->version++;
    }

    public function savePrices(): void
    {
        $level = $this->level();
        $packageIds = SimPackage::pluck('id')->map(fn ($id) => (string) $id)->flip();

        // Only real packages; "1.234,5" style commas read as a decimal point
        $clean = [];
        foreach ($this->prices as $packageId => $value) {
            $packageId = (string) $packageId;
            if (!$packageIds->has($packageId)) {
                continue;
            }
            $value = str_replace(',', '.', trim((string) $value));
            $clean[$packageId] = $value;
            if ($value !== '' && (!is_numeric($value) || (float) $value <= 0 || (float) $value > 1000000)) {
                $this->addError('prices.' . $packageId, __('messages.agency_prices_invalid'));
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        DB::transaction(function () use ($level, $clean) {
            AgencyPackagePrice::where('agency_price_level_id', $level->id)
                ->whereNotIn('sim_package_id', array_keys(array_filter($clean, fn ($v) => $v !== '')))
                ->delete();
            foreach ($clean as $packageId => $value) {
                if ($value !== '') {
                    AgencyPackagePrice::updateOrCreate(
                        ['agency_price_level_id' => $level->id, 'sim_package_id' => (int) $packageId],
                        ['price' => round((float) $value, 2)]
                    );
                }
            }
        });
        AgencyPricing::forget();

        $this->loadPrices();
        session()->flash('agency_prices_success', __('messages.agency_prices_saved'));
    }

    public function render()
    {
        $agency = $this->agency();
        $owner = $agency->owner;
        $level = $this->level();
        $general = AgencyPricing::table($agency, true);
        $generalPrices = $general['default'] ? ($general['levels'][$general['default']] ?? []) : [];

        // Our tabs' order (Türk Telekom, ⚡, eSIM …), smallest package first
        $packages = SimPackage::active()->ordered()->get();
        $groups = collect(SimPackage::TABS)
            ->mapWithKeys(fn ($tab) => [$tab => $packages->filter(fn (SimPackage $p) => $p->tabKey() === $tab)->values()])
            ->filter(fn ($group) => $group->isNotEmpty());

        $rows = $packages->mapWithKeys(fn (SimPackage $p) => [$p->id => [
            'ours' => (float) $p->price,
            'cost' => $p->ourPriceFor($owner),
            // What applies when this box is empty: the general price (for a category), else our price
            'fallback' => !$level->is_default && isset($generalPrices[$p->id]) ? $generalPrices[$p->id] : (float) $p->price,
        ]]);

        return view('livewire.agency.price-list', [
            'agency' => $agency,
            // Opened by our admin from «الوكالات», not by the agent himself
            'asAdmin' => (int) auth()->id() !== (int) $agency->owner_user_id,
            'owner' => $owner,
            'level' => $level,
            'levels' => AgencyPriceLevel::where('agency_id', $agency->id)->withCount('users')->orderByDesc('is_default')->orderBy('name')->get(),
            'groups' => $groups,
            'rows' => $rows,
            'membersCount' => User::where('agency_id', $agency->id)->whereKeyNot((int) $agency->owner_user_id)->count(),
            'members' => $level->is_default ? collect() : User::where('agency_id', $agency->id)->whereKeyNot((int) $agency->owner_user_id)
                ->orderBy('name')->limit(500)->get(['id', 'name', 'username', 'agency_price_level_id']),
        ]);
    }
}
