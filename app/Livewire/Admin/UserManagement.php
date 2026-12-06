<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\Agency;
use App\Models\User;
use App\Services\ExchangeRateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

class UserManagement extends Component
{
    use WithPagination;

    public string $searchQuery = '';
    public string $roleFilter = 'all';

    // Form fields for create/edit
    /** Tabs of the add / edit dialog and the fields on each (a failed save opens the first tab with an error) */
    public const FORM_TABS = [
        'account' => ['name', 'username', 'email', 'phone', 'password', 'role', 'is_active', 'view_only', 'two_factor_enabled', 'receives_telegram_alerts'],
        'balance' => ['balance', 'has_unlimited_balance', 'balance_limit'],
        'prices' => ['custom_vodafone_rate', 'is_wholesale', 'agency_id'],
        'api' => ['api_enabled', 'api_allowed_ips'],
    ];
    public string $formTab = 'account';

    /** Shortest password accepted (shown under the field while typing) */
    public const PASSWORD_MIN = 8;

    public ?int $editingUserId = null;
    public string $name = '';
    public string $username = '';
    public string $email = '';
    public string $phone = '';
    public string $password = '';
    public string $role = 'Customer'; // Super Admin, Agent, Customer
    public float $balance = 0.0;
    public bool $has_unlimited_balance = false;
    public float $balance_limit = 0.0;
    // Special Vodafone Cash rate (TRY → EGP); empty = the general rate
    public string $custom_vodafone_rate = '';
    // «حساب جملة»: sees and pays each SIM package's wholesale price
    public bool $is_wholesale = false;
    // «وكالة» the account belongs to ('' = ours): it sees that agency's name, logo and WhatsApp
    public string $agency_id = '';

    // Partner API (other systems order SIM packages with this account's balance)
    public bool $api_enabled = false;
    public string $api_allowed_ips = '';
    /** A key just created: shown once in the form, never stored in clear */
    public ?string $newApiToken = null;

    public bool $is_active = true;
    /** «للاطلاع فقط»: sees everything, places nothing (accounts registered from «إنشاء حساب» start so) */
    public bool $view_only = false;
    public bool $two_factor_enabled = false;
    public bool $receives_telegram_alerts = false;

    public bool $showFormModal = false;
    
    // Statement Modal
    public bool $showStatementModal = false;
    public array|\Illuminate\Database\Eloquent\Collection $statementTransactions = [];
    public string $statementUserName = '';
    public float $statementUserBalance = 0.0;

    public function updatedSearchQuery(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function createNewUser(): void
    {
        $this->resetForm();
        $this->showFormModal = true;
    }

    public function editUser(int $id): void
    {
        $this->resetForm();
        $user = User::findOrFail($id);
        
        $this->editingUserId = $user->id;
        $this->name = $user->name;
        $this->username = (string) $user->username; // accounts created by sign-up have no username
        $this->email = $user->email ?? '';
        $this->phone = $user->phone ?? '';
        $this->role = $user->roles->first()?->name ?? 'Customer';
        $this->balance = (float) $user->balance;
        $this->has_unlimited_balance = (bool) $user->has_unlimited_balance;
        $this->balance_limit = (float) $user->balance_limit;
        $this->custom_vodafone_rate = $user->hasCustomVodafoneRate() ? static::formatRate((float) $user->custom_vodafone_rate) : '';
        $this->is_wholesale = (bool) $user->is_wholesale;
        $this->agency_id = (string) ($user->agency_id ?? '');
        $this->api_enabled = (bool) $user->api_enabled;
        $this->api_allowed_ips = (string) $user->api_allowed_ips;
        $this->newApiToken = null;
        $this->is_active = $user->is_active;
        $this->view_only = $user->isViewOnly();
        $this->two_factor_enabled = $user->two_factor_enabled;
        $this->receives_telegram_alerts = $user->hasDirectPermission('receive_telegram_alerts');
        
        $this->showFormModal = true;
    }

    public function saveUser(): void
    {
        $rules = [
            'name' => 'required|string|max:255',
            'username' => 'required|string|max:255|unique:users,username' . ($this->editingUserId ? ',' . $this->editingUserId : ''),
            'email' => 'nullable|email|max:255|unique:users,email' . ($this->editingUserId ? ',' . $this->editingUserId : ''),
            'phone' => 'nullable|string|max:20|unique:users,phone' . ($this->editingUserId ? ',' . $this->editingUserId : ''),
            'balance' => 'required|numeric',
            'has_unlimited_balance' => 'required|boolean',
            'balance_limit' => 'required_if:has_unlimited_balance,false|numeric|min:0',
            'role' => 'required|exists:roles,name',
            'custom_vodafone_rate' => 'nullable|numeric|min:0.0001|max:100000',
            'api_allowed_ips' => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) {
                foreach (array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $value))) as $ip) {
                    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                        $fail(__('messages.api_invalid_ip', ['ip' => $ip]));
                        return;
                    }
                }
            }],
        ];

        if (!$this->editingUserId || $this->password !== '') {
            $rules['password'] = 'required|string|min:' . self::PASSWORD_MIN;
        }

        // Pasted values often carry spaces; emails are kept in lower case (sign-in by email)
        $this->name = trim($this->name);
        $this->username = trim($this->username);
        $this->email = Str::lower(trim($this->email));
        $this->phone = trim($this->phone);
        $this->custom_vodafone_rate = trim(str_replace(',', '.', $this->custom_vodafone_rate));
        try {
            $this->validate($rules, [
                'password.min' => __('messages.user_password_short', ['min' => self::PASSWORD_MIN]),
                'custom_vodafone_rate.numeric' => __('messages.custom_rate_invalid'),
                'custom_vodafone_rate.min' => __('messages.custom_rate_invalid'),
                'custom_vodafone_rate.max' => __('messages.custom_rate_invalid'),
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->formTab = static::tabForFields(array_keys($e->errors()));
            throw $e;
        }

        // An agency's owner stays in his agency (the field is not shown for him; «إلغاء الوكالة عن هذا الحساب» frees him)
        $ownedAgency = $this->editingUserId ? Agency::where('owner_user_id', $this->editingUserId)->first() : null;
        $agencyId = $ownedAgency?->id
            ?? ($this->agency_id !== '' && Agency::whereKey($this->agency_id)->exists() ? (int) $this->agency_id : null);
        // Agency accounts are customers only, never our staff
        if ($agencyId && in_array($this->role, ['Super Admin', 'Agent'], true)) {
            $this->addError('agency_id', __('messages.user_agency_staff'));
            $this->formTab = 'prices';
            return;
        }

        $data = [
            'name' => $this->name,
            'username' => $this->username !== '' ? $this->username : null,
            'email' => empty($this->email) ? null : $this->email,
            'phone' => empty($this->phone) ? null : $this->phone,
            'balance' => $this->balance,
            'has_unlimited_balance' => $this->has_unlimited_balance,
            'balance_limit' => $this->balance_limit,
            'is_active' => $this->is_active,
            'two_factor_enabled' => $this->two_factor_enabled,
            'api_enabled' => $this->api_enabled,
            'api_allowed_ips' => trim($this->api_allowed_ips) ?: null,
            'is_wholesale' => $this->is_wholesale,
            'agency_id' => $agencyId,
        ];

        // Special rate: fixed until changed by hand. Saving it records today's general rate,
        // so a reminder appears when the general rate moves away from it.
        if ($this->custom_vodafone_rate === '') {
            $data += ['custom_vodafone_rate' => null, 'custom_vodafone_rate_base' => null, 'custom_vodafone_rate_reviewed_at' => null];
        } else {
            $data += [
                'custom_vodafone_rate' => round((float) $this->custom_vodafone_rate, 5),
                'custom_vodafone_rate_base' => app(ExchangeRateService::class)->generalVodafoneRate(),
                'custom_vodafone_rate_reviewed_at' => now(),
            ];
        }

        if ($this->password !== '') {
            $data['password'] = Hash::make($this->password);
        }

        if ($this->editingUserId) {
            $user = User::findOrFail($this->editingUserId);
            
            $balanceBefore = $user->balance;
            // Moved to another agency (or to us): the old agency's price category no longer applies
            if ((int) $user->agency_id !== (int) $agencyId) {
                $user->forceFill(['agency_price_level_id' => null]);
            }
            
            $user->update($data);
            $user->forceFill(['view_only' => $this->view_only])->save();
            $user->syncRoles([$this->role]);
            
            if ($this->receives_telegram_alerts) {
                $user->givePermissionTo('receive_telegram_alerts');
            } else {
                $user->revokePermissionTo('receive_telegram_alerts');
            }
            
            // Check if balance was manually changed
            if ((float)$balanceBefore !== (float)$this->balance) {
                \App\Models\BalanceTransaction::create([
                    'user_id' => $user->id,
                    'admin_id' => auth()->id(),
                    'type' => 'adjustment',
                    'amount' => abs((float)$this->balance - (float)$balanceBefore),
                    'balance_before' => $balanceBefore,
                    'balance_after' => $this->balance,
                    'notes' => 'تعديل يدوي للرصيد من إدارة المستخدمين',
                ]);
            }
            
            session()->flash('success', 'تم تحديث بيانات المستخدم بنجاح.');
        } else {
            $user = User::create($data);
            $user->forceFill(['view_only' => $this->view_only])->save();
            $user->assignRole($this->role);
            
            if ($this->receives_telegram_alerts) {
                $user->givePermissionTo('receive_telegram_alerts');
            }
            
            if ((float)$this->balance != 0) {
                \App\Models\BalanceTransaction::create([
                    'user_id' => $user->id,
                    'admin_id' => auth()->id(),
                    'type' => 'adjustment',
                    'amount' => abs((float)$this->balance),
                    'balance_before' => 0,
                    'balance_after' => $this->balance,
                    'notes' => 'رصيد افتتاحي عند إنشاء الحساب',
                ]);
            }
            
            session()->flash('success', 'تم إضافة المستخدم بنجاح.');
        }

        $this->showFormModal = false;
        $this->resetForm();
    }

    /**
     * «إلغاء الوكالة عن هذا الحساب» in the edit form: an agency's owner becomes our customer again (our name, his
     * balance as it is). The agency stays, without an owner: its users keep its name and pay our prices until it is
     * given a new owner or disabled in «الوكالات». Applied at once.
     */
    public function removeAgencyFromUser(): void
    {
        $admin = auth()->user();
        abort_unless($admin && ($admin->can('manage_users') || $admin->hasRole('Super Admin')), 403);
        abort_unless($this->editingUserId, 404);

        $user = User::findOrFail($this->editingUserId);
        $agency = Agency::where('owner_user_id', $user->id)->firstOrFail();
        DB::transaction(function () use ($user, $agency) {
            $agency->update(['owner_user_id' => null]);
            $user->forceFill(['agency_id' => null, 'agency_price_level_id' => null])->save();
        });

        $this->agency_id = '';
        session()->flash('user_agency_success', __('messages.user_agency_removed', ['name' => $user->name, 'agency' => $agency->name]));
    }

    /** «🏷️ جملة» in the users list: one click switches the customer to wholesale package prices, or back. */
    public function toggleWholesale(int $id): void
    {
        $admin = auth()->user();
        abort_unless($admin && ($admin->can('manage_users') || $admin->hasRole('Super Admin')), 403);

        $user = User::findOrFail($id);
        $user->update(['is_wholesale' => !$user->is_wholesale]);
        session()->flash('success', __($user->is_wholesale ? 'messages.wholesale_turned_on' : 'messages.wholesale_turned_off', ['name' => $user->name]));
    }

    /** «✓ تفعيل» in the users list: a view-only account (registered by himself) may now order, or back */
    public function toggleViewOnly(int $id): void
    {
        $admin = auth()->user();
        abort_unless($admin && ($admin->can('manage_users') || $admin->hasRole('Super Admin')), 403);

        $user = User::findOrFail($id);
        $user->forceFill(['view_only' => !$user->isViewOnly()])->save();
        session()->flash('success', __($user->isViewOnly() ? 'messages.view_only_turned_on' : 'messages.view_only_activated', ['name' => $user->name]));
    }

    public function toggleStatus(int $id): void
    {
        $user = User::findOrFail($id);
        
        if ($user->id === auth()->id()) {
            session()->flash('error', 'لا يمكنك إيقاف حسابك الخاص.');
            return;
        }

        $user->update(['is_active' => !$user->is_active]);
        session()->flash('success', 'تم تغيير حالة المستخدم بنجاح.');
    }

    public function openStatementModal(int $id): void
    {
        $user = User::findOrFail($id);
        $this->statementUserName = $user->name;
        $this->statementUserBalance = (float) $user->balance;
        
        $this->statementTransactions = \App\Models\BalanceTransaction::where('user_id', $user->id)
            ->with('admin')
            ->orderBy('created_at', 'desc')
            ->get();
            
        $this->showStatementModal = true;
    }

    public function closeStatementModal(): void
    {
        $this->showStatementModal = false;
    }

    public function deleteUser(int $id): void
    {
        $admin = auth()->user();
        abort_unless($admin && ($admin->can('manage_users') || $admin->hasRole('Super Admin')), 403);
        $user = User::findOrFail($id);
        
        if ($user->id === auth()->id()) {
            session()->flash('error', __('messages.user_cannot_delete_self'));
            return;
        }

        // His agency's users order through him (he is paid the difference) and his balance is the agency's money:
        // the agency is disabled, or given another owner, in «الوكالات» first
        if ($agency = $user->ownedAgency) {
            session()->flash('error', __('messages.agency_owner_cannot_delete', ['name' => $user->name, 'agency' => $agency->name]));
            return;
        }

        $user->delete(); // This performs a soft delete because of the SoftDeletes trait
        session()->flash('success', __('messages.user_deleted'));
    }

    /** Creates (or replaces) the account's partner API key; shown once in the form. */
    public function generateApiKey(): void
    {
        abort_unless($this->editingUserId, 404);
        $user = User::findOrFail($this->editingUserId);

        $this->newApiToken = $user->issueApiToken();
        $this->api_enabled = true;
    }

    /** The key stops working at once. */
    public function revokeApiKey(): void
    {
        abort_unless($this->editingUserId, 404);
        User::findOrFail($this->editingUserId)->revokeApiToken();

        $this->newApiToken = null;
        $this->api_enabled = false;
    }

    /** Keep this customer's special rate as it is, reviewed against today's general rate. */
    public function keepCustomRate(int $id): void
    {
        $user = User::findOrFail($id);
        $user->markCustomVodafoneRateReviewed(app(ExchangeRateService::class)->generalVodafoneRate());
        session()->flash('success', __('messages.custom_rate_kept', ['name' => $user->name]));
    }

    /** Keep every special rate that is waiting for review as it is. */
    public function keepAllCustomRates(): void
    {
        $general = app(ExchangeRateService::class)->generalVodafoneRate();
        $users = User::customVodafoneRatesToReview($general);

        foreach ($users as $user) {
            $user->markCustomVodafoneRateReviewed($general);
        }

        session()->flash('success', __('messages.custom_rate_all_kept', ['count' => $users->count()]));
    }

    /** 1.66000 → "1.66", 1.70000 → "1.70", 1.65500 → "1.655" (at least two decimals) */
    public static function formatRate(float $rate): string
    {
        [$whole, $decimals] = explode('.', number_format($rate, 5, '.', ''));

        return $whole . '.' . str_pad(rtrim($decimals, '0'), 2, '0');
    }

    public static function tabForFields(array $fields): string
    {
        foreach (self::FORM_TABS as $tab => $tabFields) {
            if (array_intersect($fields, $tabFields)) {
                return $tab;
            }
        }

        return 'account';
    }

    public function closeModal(): void
    {
        $this->showFormModal = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingUserId', 'name', 'username', 'email', 'phone', 'password', 'balance', 'has_unlimited_balance', 'balance_limit', 'custom_vodafone_rate', 'is_wholesale', 'agency_id', 'api_enabled', 'api_allowed_ips', 'newApiToken', 'role', 'is_active', 'two_factor_enabled', 'receives_telegram_alerts', 'formTab', 'view_only']);
        $this->resetValidation();
        $this->role = 'Customer';
    }

    public function render()
    {
        $query = User::query()->with('roles');

        if ($this->searchQuery) {
            $query->where(function ($q) {
                $q->where('name', 'like', '%' . $this->searchQuery . '%')
                  ->orWhere('username', 'like', '%' . $this->searchQuery . '%')
                  ->orWhere('phone', 'like', '%' . $this->searchQuery . '%');
            });
        }

        if ($this->roleFilter !== 'all') {
            $query->role($this->roleFilter);
        }

        $users = $query->latest()->paginate(10);
        $availableRoles = \Spatie\Permission\Models\Role::all();

        $generalVodafoneRate = app(ExchangeRateService::class)->generalVodafoneRate();
        $customRatesToReview = User::customVodafoneRatesToReview($generalVodafoneRate);
        $editingUser = $this->editingUserId ? User::find($this->editingUserId) : null;

        $agencies = Agency::orderBy('name')->get(['id', 'name', 'is_active', 'owner_user_id']);
        // «الوكالة» column: owners found by the agency itself (his own agency_id may be missing on old accounts)
        $ownerAgencies = $agencies->whereNotNull('owner_user_id')->keyBy('owner_user_id');
        $editingOwnedAgency = $editingUser
            ? Agency::withCount(['users as members_count' => fn ($q) => $q->whereKeyNot($editingUser->id)])->where('owner_user_id', $editingUser->id)->first()
            : null;

        return view('livewire.admin.user-management', compact('users', 'availableRoles', 'generalVodafoneRate', 'customRatesToReview', 'editingUser', 'agencies', 'ownerAgencies', 'editingOwnedAgency'));
    }
}
