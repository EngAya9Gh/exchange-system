<?php

namespace App\Livewire\Admin;

use App\Models\Agency;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * «الوكالات»: a wholesaler's name, WhatsApp number, logo and entry link. His users see them instead of ours;
 * prices, balances and orders stay ours.
 */
class AgenciesManager extends Component
{
    use WithFileUploads;

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $slug = '';
    public string $whatsapp = '';
    // The wholesaler who owns it and manages its users: an existing account (by username, '' = none yet) …
    public string $ownerMode = 'existing';
    public string $ownerUsername = '';
    // Typed in the searchable list of existing accounts (name, username or phone)
    public string $ownerSearch = '';
    // … or a new account opened right here
    public string $newOwnerName = '';
    public string $newOwnerUsername = '';
    public string $newOwnerPhone = '';
    public string $newOwnerPassword = '';
    public bool $newOwnerWholesale = true;
    public bool $isActive = true;
    public $logo = null;
    public ?string $currentLogo = null;
    /** The agency whose prices are open («الأسعار»), null = closed */
    #[\Livewire\Attributes\Locked]
    public ?int $pricesAgencyId = null;
    /** The agency whose owner's special wholesale price is open («سعر الجملة للوكيل»), null = closed */
    #[\Livewire\Attributes\Locked]
    public ?int $wholesaleAgencyId = null;

    public function mount(): void
    {
        $this->authorizeManage();
    }

    protected function authorizeManage(): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->can('manage_users') || $user->hasRole('Super Admin')), 403);
    }

    public function create(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->ownerMode = 'new'; // a new agency usually comes with a new account for its owner
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeManage();
        $agency = Agency::findOrFail($id);
        $this->resetForm();
        $this->editingId = $agency->id;
        $this->name = $agency->name;
        $this->slug = $agency->slug;
        $this->whatsapp = (string) $agency->whatsapp;
        $this->ownerUsername = (string) $agency->owner?->username;
        $this->ownerMode = 'existing';
        $this->isActive = $agency->is_active;
        $this->currentLogo = $agency->logoUrl();
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->authorizeManage();

        // The link word: typed, or made from the name; latin letters, digits and dashes only
        $this->slug = Str::slug(trim($this->slug) !== '' ? $this->slug : $this->name);
        $this->whatsapp = (string) Agency::normalizeWhatsapp($this->whatsapp);

        $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/', 'unique:agencies,slug' . ($this->editingId ? ',' . $this->editingId : '')],
            'whatsapp' => ['required', 'regex:/^\d{10,15}$/'],
            'logo' => ['nullable', 'image', 'max:2048'],
        ], [
            'slug.required' => __('messages.agency_slug_required'),
            'slug.regex' => __('messages.agency_slug_required'),
            'slug.unique' => __('messages.agency_slug_taken'),
            'whatsapp.required' => __('messages.agency_whatsapp_invalid'),
            'whatsapp.regex' => __('messages.agency_whatsapp_invalid'),
        ]);

        // The owner: a new customer account opened here, or an existing one not owning / belonging to another
        // agency (two levels only)
        $owner = null;
        if ($this->ownerMode === 'new') {
            $this->newOwnerUsername = trim($this->newOwnerUsername);
            $this->newOwnerPhone = preg_replace('/[\s\-()]+/', '', trim($this->newOwnerPhone));
            $this->validate([
                'newOwnerName' => ['required', 'string', 'max:255'],
                'newOwnerUsername' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_.\-]+$/', 'unique:users,username'],
                'newOwnerPhone' => ['nullable', 'string', 'max:20', 'unique:users,phone'],
                'newOwnerPassword' => ['required', 'string', 'min:8'],
            ], [
                'newOwnerUsername.regex' => __('messages.agency_username_format'),
            ], [
                'newOwnerName' => __('messages.agency_user_name'),
                'newOwnerUsername' => __('messages.agency_user_username'),
                'newOwnerPhone' => __('messages.agency_user_phone'),
                'newOwnerPassword' => __('messages.agency_user_password'),
            ]);
        } else {
            $this->ownerUsername = trim($this->ownerUsername);
            if ($this->ownerUsername !== '') {
                $owner = User::where('username', $this->ownerUsername)->first();
                $problem = $owner ? $this->ownerProblem($owner) : 'messages.agency_owner_not_found';
                if ($problem) {
                    $this->addError('ownerUsername', __($problem));
                    return;
                }
            }
        }

        $data = ['name' => trim($this->name), 'slug' => $this->slug, 'whatsapp' => $this->whatsapp, 'is_active' => $this->isActive];
        if ($this->logo) {
            $stored = $this->logo->store('agencies', 'public');
            if (!$stored) {
                $this->addError('logo', __('messages.agency_logo_upload_failed'));
                return;
            }
            $data['logo_path'] = 'storage/' . $stored;
        }

        DB::transaction(function () use ($data, &$owner) {
            if ($this->ownerMode === 'new') {
                // A customer account like any other (never staff), marked wholesale if chosen
                $owner = User::create([
                    'name' => trim($this->newOwnerName),
                    'username' => $this->newOwnerUsername,
                    'phone' => $this->newOwnerPhone !== '' ? $this->newOwnerPhone : null,
                    'password' => Hash::make($this->newOwnerPassword),
                    'balance' => 0,
                    'two_factor_enabled' => false,
                ]);
                $owner->forceFill(['is_wholesale' => $this->newOwnerWholesale])->save();
                $owner->assignRole('Customer');
            }

            $agency = Agency::updateOrCreate(['id' => $this->editingId], $data + ['owner_user_id' => $owner?->id]);
            // The owner sees his own brand too
            if ($owner && $owner->agency_id !== $agency->id) {
                $owner->forceFill(['agency_id' => $agency->id])->save();
            }
        });

        $this->showForm = false;
        $this->resetForm();
        session()->flash('agency_success', __('messages.agency_saved'));
    }

    /** Why this account cannot own the agency being edited (null = it can): never staff, two levels only */
    protected function ownerProblem(User $owner): ?string
    {
        return match (true) {
            $owner->hasAnyRole(['Super Admin', 'Agent']) => 'messages.agency_owner_is_staff',
            $owner->ownedAgency && $owner->ownedAgency->id !== $this->editingId => 'messages.agency_owner_has_agency',
            $owner->agency_id && $owner->agency_id !== $this->editingId => 'messages.agency_owner_in_other_agency',
            default => null,
        };
    }

    /** Picked from the searchable list */
    public function selectOwner(int $id): void
    {
        $this->authorizeManage();
        $owner = User::findOrFail($id);
        if ($problem = $this->ownerProblem($owner)) {
            $this->addError('ownerUsername', __($problem));
            return;
        }
        $this->resetErrorBag('ownerUsername');
        $this->ownerUsername = (string) $owner->username;
        $this->ownerSearch = '';
    }

    public function clearOwner(): void
    {
        $this->ownerUsername = '';
        $this->ownerSearch = '';
    }

    public function removeLogo(): void
    {
        $this->authorizeManage();
        if ($this->editingId) {
            Agency::whereKey($this->editingId)->update(['logo_path' => null]);
        }
        $this->currentLogo = null;
        $this->logo = null;
    }

    /** Disabled: its users cannot log in or order (they are shown the agency's number) and «لوحة الوكالة» stops; the owner's own account works (2026-12-08). Nothing is deleted. */
    public function toggleActive(int $id): void
    {
        $this->authorizeManage();
        $agency = Agency::findOrFail($id);
        $agency->update(['is_active' => !$agency->is_active]);
    }

    /** The agent's own prices for his users, set here for an agent who cannot set them himself */
    public function openPrices(int $id): void
    {
        $this->authorizeManage();
        $this->pricesAgencyId = Agency::findOrFail($id)->id;
    }

    public function closePrices(): void
    {
        $this->pricesAgencyId = null;
    }

    /** What this agent pays us: the general wholesale price, or his own on some packages */
    public function openWholesale(int $id): void
    {
        $this->authorizeManage();
        $this->wholesaleAgencyId = Agency::findOrFail($id)->id;
    }

    public function closeWholesale(): void
    {
        $this->wholesaleAgencyId = null;
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'slug', 'whatsapp', 'ownerMode', 'ownerUsername', 'ownerSearch', 'newOwnerName', 'newOwnerUsername', 'newOwnerPhone', 'newOwnerPassword', 'newOwnerWholesale', 'isActive', 'logo', 'currentLogo']);
    }

    public function render()
    {
        // The owner list: accounts matching what was typed (staff never listed); those that cannot own this
        // agency are shown greyed out with the reason
        $ownerResults = collect();
        $search = trim($this->ownerSearch);
        if ($this->showForm && $this->ownerMode === 'existing' && $search !== '') {
            $ownerResults = User::with(['ownedAgency', 'agency'])
                ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['Super Admin', 'Agent']))
                ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"))
                ->orderBy('name')
                ->limit(8)
                ->get()
                ->map(fn (User $user) => [$user, $this->ownerProblem($user)]);
        }

        return view('livewire.admin.agencies-manager', [
            'agencies' => Agency::with('owner')->withCount(['users', 'wholesalePrices'])->withSum('users', 'balance')->orderBy('name')->get(),
            'ownerResults' => $ownerResults,
            'pricesAgency' => $this->pricesAgencyId ? Agency::find($this->pricesAgencyId) : null,
            'wholesaleAgency' => $this->wholesaleAgencyId ? Agency::find($this->wholesaleAgencyId) : null,
            'selectedOwner' => $this->showForm && $this->ownerMode === 'existing' && $this->ownerUsername !== ''
                ? User::where('username', $this->ownerUsername)->first()
                : null,
        ]);
    }
}
