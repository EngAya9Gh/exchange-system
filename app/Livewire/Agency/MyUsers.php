<?php

namespace App\Livewire\Agency;

use App\Exceptions\AgencyBalanceException;
use App\Models\Agency;
use App\Models\BalanceTransaction;
use App\Models\User;
use App\Services\AgencyBalanceService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «إدارة مستخدميني»: an agency owner (wholesaler) manages his own users — opens accounts, edits them, switches them
 * on and off, tops them up from his own balance (or takes balance back), and gives them partner API keys.
 * Two levels only: his users are plain customers of his agency (they see his name, logo and number).
 * The admin keeps the main control (agencies screen, users screen).
 */
class MyUsers extends Component
{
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

    public function mount(): void
    {
        $this->agency();
    }

    protected function agency(): Agency
    {
        $agency = auth()->user()?->ownedAgency;
        abort_unless($agency, 403);

        return $agency;
    }

    /** One of the owner's own users (never himself, never another agency's) */
    protected function member(int $id): User
    {
        $agency = $this->agency();

        return User::where('agency_id', $agency->id)->where('id', '!=', $agency->owner_user_id)->findOrFail($id);
    }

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

        if ($this->editingId) {
            $this->member($this->editingId)->update($data);
            session()->flash('agency_users_success', __('messages.agency_user_updated'));
        } else {
            $member = User::create($data + ['balance' => 0, 'two_factor_enabled' => false]);
            $member->forceFill(['agency_id' => $agency->id])->save();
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
        $this->reset(['editingId', 'name', 'username', 'phone', 'password', 'isActive']);
    }

    public function render()
    {
        $agency = $this->agency();
        $owner = auth()->user()->fresh();
        $search = trim($this->search);

        $members = User::where('agency_id', $agency->id)
            ->where('id', '!=', $agency->owner_user_id)
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$search}%")
                ->orWhere('username', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderBy('name')
            ->limit(300)
            ->get();

        $allMembers = User::where('agency_id', $agency->id)->where('id', '!=', $agency->owner_user_id);

        return view('livewire.agency.my-users', [
            'agency' => $agency,
            'owner' => $owner,
            'members' => $members,
            'membersCount' => (clone $allMembers)->count(),
            'membersBalance' => (float) (clone $allMembers)->sum('balance'),
            'balanceMember' => $this->balanceUserId ? $members->firstWhere('id', $this->balanceUserId) ?? $this->member($this->balanceUserId) : null,
            'apiMember' => $this->apiUserId ? $this->member($this->apiUserId) : null,
            'statementMember' => $this->statementUserId ? $this->member($this->statementUserId) : null,
            'statement' => $this->statementUserId
                ? BalanceTransaction::where('user_id', $this->statementUserId)->latest('id')->limit(100)->get()
                : collect(),
        ])->layout('layouts.app');
    }
}
