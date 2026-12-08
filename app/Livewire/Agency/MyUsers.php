<?php

namespace App\Livewire\Agency;

use App\Exceptions\AgencyBalanceException;
use App\Models\Agency;
use App\Models\AgencyPriceLevel;
use App\Models\BalanceTransaction;
use App\Models\DepositRequest;
use App\Models\SimOrder;
use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use App\Services\AgencyBalanceService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * «لوحة الوكالة»: an agency owner (wholesaler) runs his agency himself.
 *  - users: opens accounts, edits them, switches them on and off, tops them up from his own balance (or takes
 *    balance back) and gives them partner API keys;
 *  - orders: his users' package orders;
 *  - deposits: his users' «إضافة رصيد» requests — approving one moves the amount from his balance to the user's;
 *  - prices: his own package prices for his users, by category (PriceList); he keeps the difference on each order;
 *  - settings: his agency's name, logo, color, WhatsApp number and the accounts his users pay him through.
 * Two levels only: his users are plain customers of his agency (they see his brand). The admin keeps the main
 * control (agencies screen: link, switching the whole agency off).
 */
class MyUsers extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const TABS = ['users', 'orders', 'deposits', 'prices', 'settings'];

    #[Url(except: 'users')]
    public string $tab = 'users';

    public string $search = '';

    // Account form
    public bool $showForm = false;
    #[Locked]
    public ?int $editingId = null;
    public string $name = '';
    public string $username = '';
    public string $phone = '';
    public string $password = '';
    public bool $isActive = true;
    /** His price category ('' = the general prices) */
    public $priceLevelId = '';

    // Balance move
    #[Locked]
    public ?int $balanceUserId = null;
    public string $balanceDirection = AgencyBalanceService::TOP_UP;
    public $balanceAmount = '';
    public string $balanceNote = '';

    // API key
    #[Locked]
    public ?int $apiUserId = null;
    public string $apiAllowedIps = '';
    /** A key just created: shown once, never stored in clear */
    public ?string $newApiToken = null;

    // Statement
    #[Locked]
    public ?int $statementUserId = null;

    // Orders tab ('' = all his users)
    public $ordersUserId = '';
    public string $ordersSearch = '';

    // Deposit requests tab
    public string $depositFilter = 'pending';

    // Settings tab
    public string $agencyName = '';
    public string $agencyWhatsapp = '';
    public string $agencyColor = '';
    public $agencyLogo = null;
    /** @var array<int, array{name: string, details: string, logo: ?string}> */
    public array $paymentMethods = [];

    public function mount(): void
    {
        if ($this->ownAgency()->is_active) {
            $this->loadSettings();
        }
    }

    /** The agency this account owns, enabled or stopped */
    protected function ownAgency(): Agency
    {
        $agency = auth()->user()?->ownedAgency;
        abort_unless($agency, 403);

        return $agency;
    }

    /** Managing it (users, orders, deposits, prices, brand): only while the admin keeps it enabled */
    protected function agency(): Agency
    {
        $agency = $this->ownAgency();
        abort_unless($agency->is_active, 403);

        return $agency;
    }

    /** One of the owner's own users (never himself, never another agency's) */
    protected function member(int $id): User
    {
        $agency = $this->agency();

        return User::where('agency_id', $agency->id)->where('id', '!=', $agency->owner_user_id)->findOrFail($id);
    }

    /** Ids of the owner's users, as a subquery */
    protected function memberIds(Agency $agency)
    {
        return User::select('id')->where('agency_id', $agency->id)->where('id', '!=', $agency->owner_user_id);
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'users';
        $this->closeModals();
    }

    /* ───────────── Users ───────────── */

    public function create(): void
    {
        $this->agency();
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $member = $this->member($id);
        $this->resetForm();
        $this->editingId = $member->id;
        $this->name = $member->name;
        $this->username = (string) $member->username;
        $this->phone = (string) $member->phone;
        $this->isActive = (bool) $member->is_active;
        $this->priceLevelId = (string) ($member->agency_price_level_id ?? '');
        $this->showForm = true;
    }

    public function save(): void
    {
        $agency = $this->agency();
        if ($this->editingId) {
            $this->member($this->editingId);
        }

        $this->username = trim($this->username);
        $this->phone = preg_replace('/[\s\-()]+/', '', trim($this->phone));
        $ignore = $this->editingId ? ',' . $this->editingId : '';

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9_.\-]+$/', 'unique:users,username' . $ignore],
            'phone' => ['nullable', 'string', 'max:20', 'unique:users,phone' . $ignore],
            'password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8'],
        ], [
            'username.regex' => __('messages.agency_username_format'),
        ], [
            'name' => __('messages.agency_user_name'),
            'username' => __('messages.agency_user_username'),
            'phone' => __('messages.agency_user_phone'),
            'password' => __('messages.agency_user_password'),
        ]);

        $data = [
            'name' => trim($this->name),
            'username' => $this->username,
            'phone' => $this->phone !== '' ? $this->phone : null,
            'is_active' => $this->isActive,
        ];
        if ($this->password !== '') {
            $data['password'] = Hash::make($this->password);
        }
        // Only one of his own categories (anything else: the general prices)
        $level = (int) $this->priceLevelId
            ? AgencyPriceLevel::where('agency_id', $agency->id)->where('is_default', false)->find((int) $this->priceLevelId)
            : null;

        if ($this->editingId) {
            $member = $this->member($this->editingId);
            $member->update($data);
            $member->forceFill(['agency_price_level_id' => $level?->id])->save();
            session()->flash('agency_users_success', __('messages.agency_user_updated'));
        } else {
            // Always a customer of the agency: no third level, never staff
            $member = User::create($data + ['balance' => 0, 'two_factor_enabled' => false]);
            $member->forceFill(['agency_id' => $agency->id, 'agency_price_level_id' => $level?->id])->save();
            $member->assignRole('Customer');
            session()->flash('agency_users_success', __('messages.agency_user_created', ['username' => $member->username]));
        }

        $this->showForm = false;
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $member = $this->member($id);
        $member->update(['is_active' => !$member->is_active]);
    }

    public function openBalance(int $id, string $direction = AgencyBalanceService::TOP_UP): void
    {
        $this->member($id);
        $this->resetValidation();
        $this->balanceUserId = $id;
        $this->balanceDirection = $direction === AgencyBalanceService::TAKE_BACK ? AgencyBalanceService::TAKE_BACK : AgencyBalanceService::TOP_UP;
        $this->balanceAmount = '';
        $this->balanceNote = '';
    }

    public function saveBalance(): void
    {
        $member = $this->member((int) $this->balanceUserId);
        $this->validate([
            'balanceAmount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'balanceNote' => ['nullable', 'string', 'max:150'],
            'balanceDirection' => ['required', 'in:' . AgencyBalanceService::TOP_UP . ',' . AgencyBalanceService::TAKE_BACK],
        ], [], ['balanceAmount' => __('messages.agency_amount')]);

        try {
            app(AgencyBalanceService::class)->transfer(auth()->user(), $member, (float) $this->balanceAmount, $this->balanceDirection, $this->balanceNote);
        } catch (AgencyBalanceException $e) {
            $this->addError('balanceAmount', $e->getMessage());
            return;
        } catch (\Throwable $e) {
            Log::error('Agency balance move failed: ' . $e->getMessage(), ['owner' => auth()->id(), 'member' => $member->id]);
            $this->addError('balanceAmount', __('messages.agency_balance_error'));
            return;
        }

        session()->flash('agency_users_success', __($this->balanceDirection === AgencyBalanceService::TOP_UP ? 'messages.agency_topped_up' : 'messages.agency_taken_back', [
            'amount' => number_format((float) $this->balanceAmount, 2),
            'name' => $member->name,
        ]));
        $this->balanceUserId = null;
    }

    public function openApi(int $id): void
    {
        $member = $this->member($id);
        $this->apiUserId = $member->id;
        $this->apiAllowedIps = (string) $member->api_allowed_ips;
        $this->newApiToken = null;
        $this->resetValidation();
    }

    public function issueApiKey(): void
    {
        $member = $this->member((int) $this->apiUserId);
        $this->newApiToken = $member->issueApiToken();
    }

    public function revokeApiKey(): void
    {
        $this->member((int) $this->apiUserId)->revokeApiToken();
        $this->newApiToken = null;
    }

    public function saveApiIps(): void
    {
        $member = $this->member((int) $this->apiUserId);
        $this->validate(['apiAllowedIps' => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) {
            foreach (array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $value))) as $ip) {
                if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                    $fail(__('messages.api_invalid_ip', ['ip' => $ip]));
                    return;
                }
            }
        }]]);
        $member->update(['api_allowed_ips' => trim($this->apiAllowedIps) ?: null]);
        session()->flash('agency_api_success', __('messages.agency_api_ips_saved'));
    }

    public function openStatement(int $id): void
    {
        $this->statementUserId = $this->member($id)->id;
    }

    /* ───────────── Orders ───────────── */

    /** «الطلبات» on a user's row: his orders only */
    public function showOrders(int $id): void
    {
        $this->ordersUserId = $this->member($id)->id;
        $this->ordersSearch = '';
        $this->tab = 'orders';
        $this->resetPage('ordersPage');
    }

    public function updatedOrdersUserId(): void
    {
        $this->resetPage('ordersPage');
    }

    public function updatedOrdersSearch(): void
    {
        $this->resetPage('ordersPage');
    }

    /* ───────────── Deposit requests ───────────── */

    public function updatedDepositFilter(): void
    {
        $this->resetPage('depositsPage');
    }

    /** Approve: the amount moves from the owner's balance to the user's (both statements show it) */
    public function approveDeposit(int $id): void
    {
        $agency = $this->agency();
        $owner = auth()->user();
        $approved = null;

        try {
            DB::transaction(function () use ($agency, $owner, $id, &$approved) {
                $request = DepositRequest::where('agency_id', $agency->id)->lockForUpdate()->findOrFail($id);
                if ($request->status !== 'pending') {
                    throw new AgencyBalanceException(__('messages.agency_deposit_already_done'));
                }

                app(AgencyBalanceService::class)->transfer(
                    $owner,
                    $this->member((int) $request->user_id),
                    (float) $request->amount,
                    AgencyBalanceService::TOP_UP,
                    __('messages.agency_deposit_tx_note', ['id' => $request->id, 'method' => $request->method], 'ar'),
                );
                $request->update(['status' => 'approved']);
                $approved = $request;
            });
        } catch (AgencyBalanceException $e) {
            session()->flash('agency_deposits_error', $e->getMessage());
            return;
        } catch (ModelNotFoundException $e) {
            session()->flash('agency_deposits_error', __('messages.agency_member_not_found'));
            return;
        } catch (\Throwable $e) {
            Log::error('Agency deposit approval failed: ' . $e->getMessage(), ['owner' => $owner->id, 'request' => $id]);
            session()->flash('agency_deposits_error', __('messages.agency_balance_error'));
            return;
        }

        try {
            $approved->user?->notify(new PaymentReceivedNotification((float) $approved->amount, $approved->method));
        } catch (\Throwable $e) {
            Log::warning('Deposit approval notification failed: ' . $e->getMessage(), ['request' => $approved->id]);
        }

        session()->flash('agency_deposits_success', __('messages.agency_deposit_approved', [
            'amount' => number_format((float) $approved->amount, 2),
            'name' => $approved->user?->name,
        ]));
    }

    public function rejectDeposit(int $id): void
    {
        $agency = $this->agency();
        $request = DepositRequest::where('agency_id', $agency->id)->findOrFail($id);
        if ($request->status === 'pending') {
            $request->update(['status' => 'rejected']);
            session()->flash('agency_deposits_success', __('messages.agency_deposit_rejected'));
        }
    }

    /* ───────────── Settings ───────────── */

    protected function loadSettings(): void
    {
        $agency = $this->agency();
        $this->agencyName = $agency->name;
        $this->agencyWhatsapp = (string) $agency->whatsapp;
        $this->agencyColor = (string) Agency::normalizeColor($agency->color);
        $this->paymentMethods = $agency->paymentMethods();
        $this->agencyLogo = null;
    }

    /** A ready-made method (شام كاش, بنك ايش, تواصل: name and logo filled in) or an empty one */
    public function addPaymentMethod(?string $preset = null): void
    {
        if (count($this->paymentMethods) >= Agency::MAX_PAYMENT_METHODS) {
            return;
        }
        $ready = Agency::PAYMENT_PRESETS[$preset ?? ''] ?? null;
        $this->paymentMethods[] = ['name' => $ready['name'] ?? '', 'details' => '', 'logo' => $ready['logo'] ?? null];
    }

    public function removePaymentMethod(int $index): void
    {
        unset($this->paymentMethods[$index]);
        $this->paymentMethods = array_values($this->paymentMethods);
    }

    public function saveSettings(): void
    {
        $agency = $this->agency();

        $this->agencyWhatsapp = (string) Agency::normalizeWhatsapp($this->agencyWhatsapp);
        $this->agencyColor = (string) Agency::normalizeColor($this->agencyColor);
        $this->paymentMethods = collect($this->paymentMethods)
            ->map(fn ($m) => Agency::cleanPaymentMethod((array) $m))
            ->reject(fn ($m) => $m['name'] === '' && $m['details'] === '')
            ->values()
            ->all();

        $this->validate([
            'agencyName' => ['required', 'string', 'max:100'],
            'agencyWhatsapp' => ['required', 'regex:/^\d{10,15}$/'],
            'agencyColor' => ['nullable', 'regex:/^#[0-9a-f]{6}$/'],
            'agencyLogo' => ['nullable', 'image', 'max:2048'],
            'paymentMethods' => ['array', 'max:' . Agency::MAX_PAYMENT_METHODS],
            'paymentMethods.*.name' => ['required', 'string', 'max:60'],
            'paymentMethods.*.details' => ['required', 'string', 'max:300'],
        ], [
            'agencyWhatsapp.required' => __('messages.agency_whatsapp_invalid'),
            'agencyWhatsapp.regex' => __('messages.agency_whatsapp_invalid'),
            'paymentMethods.*.name.required' => __('messages.agency_method_name_required'),
            'paymentMethods.*.details.required' => __('messages.agency_method_details_required'),
        ], [
            'agencyName' => __('messages.agency_name'),
            'agencyLogo' => __('messages.agency_logo'),
        ]);

        $data = [
            'name' => trim($this->agencyName),
            'whatsapp' => $this->agencyWhatsapp,
            'color' => $this->agencyColor !== '' ? $this->agencyColor : null,
            'payment_methods' => $this->paymentMethods ?: null,
        ];
        if ($this->agencyLogo) {
            $stored = $this->agencyLogo->store('agencies', 'public');
            if (!$stored) {
                $this->addError('agencyLogo', __('messages.agency_logo_upload_failed'));
                return;
            }
            $data['logo_path'] = 'storage/' . $stored;
        }
        $agency->update($data);

        $this->loadSettings();
        session()->flash('agency_settings_success', __('messages.agency_settings_saved'));
    }

    public function removeLogo(): void
    {
        $this->agency()->update(['logo_path' => null]);
        $this->agencyLogo = null;
    }

    /* ───────────── Common ───────────── */

    public function closeModals(): void
    {
        $this->balanceUserId = null;
        $this->apiUserId = null;
        $this->newApiToken = null;
        $this->statementUserId = null;
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->resetForm();
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->reset(['editingId', 'name', 'username', 'phone', 'password', 'isActive', 'priceLevelId']);
    }

    /** What the owner sees for an order (no supplier names or costs): label + colors */
    public static function orderState(SimOrder $order): array
    {
        return match (true) {
            $order->status === SimOrder::STATUS_REJECTED => [__('messages.sim_status_rejected'), 'bg-rose-100 text-rose-800'],
            $order->status === SimOrder::STATUS_PENDING => [__('messages.sim_status_pending'), 'bg-amber-100 text-amber-800'],
            $order->api_status === SimOrder::API_WAITING_BALANCE => [__('messages.sim_status_waiting'), 'bg-amber-100 text-amber-800'],
            in_array($order->api_status, SimOrder::API_OPEN_STATES, true) => [__('messages.sim_status_loading'), 'bg-sky-100 text-sky-800'],
            $order->api_status === SimOrder::API_SUCCESS => [__('messages.sim_status_loaded'), 'bg-emerald-100 text-emerald-800'],
            default => [__('messages.sim_status_completed'), 'bg-emerald-100 text-emerald-800'],
        };
    }

    public function render()
    {
        // Stopped by the admin: its users cannot sign in, and the panel says so (the owner's own account works)
        $stopped = $this->ownAgency();
        if (!$stopped->is_active) {
            return view('livewire.agency.stopped', ['agency' => $stopped])->layout('layouts.app');
        }

        $agency = $this->agency();
        if (!in_array($this->tab, self::TABS, true)) {
            $this->tab = 'users';
        }
        $owner = auth()->user()->fresh();
        $allMembers = User::where('agency_id', $agency->id)->where('id', '!=', $agency->owner_user_id);
        $pendingDeposits = DepositRequest::where('agency_id', $agency->id)->where('status', 'pending')->count();

        $data = [
            'agency' => $agency,
            'owner' => $owner,
            'membersCount' => (clone $allMembers)->count(),
            'membersBalance' => (float) (clone $allMembers)->sum('balance'),
            'pendingDeposits' => $pendingDeposits,
            'members' => collect(),
            'orders' => null,
            'deposits' => null,
            'memberOptions' => collect(),
            'priceLevels' => AgencyPriceLevel::where('agency_id', $agency->id)->where('is_default', false)->orderBy('name')->get(['id', 'name']),
            'profitTotal' => 0.0,
            'profitMonth' => 0.0,
        ];

        if ($this->tab === 'users') {
            $search = trim($this->search);
            $data['members'] = (clone $allMembers)
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")))
                ->orderBy('name')
                ->limit(300)
                ->get();
        } elseif ($this->tab === 'orders') {
            $search = trim($this->ordersSearch);
            $data['memberOptions'] = (clone $allMembers)->orderBy('name')->get(['id', 'name', 'username']);
            $data['orders'] = SimOrder::with('user:id,name,username')
                ->whereIn('user_id', $this->memberIds($agency))
                ->when((int) $this->ordersUserId, fn ($q) => $q->where('user_id', (int) $this->ordersUserId))
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('phone_number', 'like', "%{$search}%")
                    ->orWhere('order_number', 'like', "%{$search}%")))
                ->latest('id')
                ->paginate(25, pageName: 'ordersPage');
            // His difference on his users' orders (refunded ones are taken back)
            $profits = SimOrder::where('agency_owner_id', $owner->id)->where('status', '!=', SimOrder::STATUS_REJECTED);
            $data['profitTotal'] = (float) (clone $profits)->sum('agency_profit');
            $data['profitMonth'] = (float) (clone $profits)->where('created_at', '>=', now()->startOfMonth())->sum('agency_profit');
        } elseif ($this->tab === 'deposits') {
            $data['deposits'] = DepositRequest::with('user:id,name,username,balance')
                ->where('agency_id', $agency->id)
                ->when($this->depositFilter !== 'all', fn ($q) => $q->where('status', $this->depositFilter))
                ->latest('id')
                ->paginate(25, pageName: 'depositsPage');
        }

        $data['balanceMember'] = $this->balanceUserId ? $this->member($this->balanceUserId) : null;
        $data['apiMember'] = $this->apiUserId ? $this->member($this->apiUserId) : null;
        $data['statementMember'] = $this->statementUserId ? $this->member($this->statementUserId) : null;
        $data['statement'] = $this->statementUserId
            ? BalanceTransaction::where('user_id', $this->statementUserId)->latest('id')->limit(100)->get()
            : collect();

        return view('livewire.agency.my-users', $data)->layout('layouts.app');
    }
}
