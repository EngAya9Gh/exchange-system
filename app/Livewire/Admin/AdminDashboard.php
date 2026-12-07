<?php

declare(strict_types=1);

namespace App\Livewire\Admin;

use App\Models\CommissionTier;
use App\Models\ExchangeRate;
use App\Models\Setting;
use App\Models\Transfer;
use App\Models\User;
use App\Services\CommissionCalculator;
use App\Services\ExchangeRateService;
use App\Services\SecretCodeGenerator;
use App\Services\ReceiptService;
use App\Notifications\TransferStatusNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Livewire\Actions\Logout;
use Livewire\Component;
use Livewire\WithPagination;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class AdminDashboard extends Component
{
    use WithPagination;

    // Context state
    public string $systemContext = 'transfers';

    // Tabs state
    #[Url(history: true)]
    public string $activeTab = ''; // Set dynamically in mount

    // Manual form state
    public $sender_name = '';
    public $sender_phone = '';
    public $destination = 'جميع المحافظات - فودافون مباشر';
    public $address = '';
    public $notes = '';
    public $recipient_name = '';
    public $recipient_phone = '';
    public $amount = 0;
    public $source_currency = 'TRY';
    public $target_currency = 'EGP';
    public $exchange_rate = 0.0;
    public $commission = 0.0;
    public $received_amount = 0.0;
    public $total_to_pay = 0.0;
    public $manual_fee = ''; // Manual wages

    // Search and filter in ledger
    public string $searchQuery = '';
    public $ledgerStatusFilter = 'all';
    public $ledgerDateFilter = 'all';
    public $ledgerCurrencyFilter = 'all';

    // Rate adjustment state
    public array $adjustedRates = [];

    // Receipt modal state
    public ?Transfer $selectedTransfer = null;
    public bool $showReceiptModal = false;
    public string $receiptPdfUrl = '';

    // Commissions state
    public bool $enableAutomatedCommissions = true;
    public float $defaultCommission = 2.0;
    public $tierMinAmount = '';
    public $tierMaxAmount = '';
    public $tierTargetRole = 'all'; // all, agent, customer
    public $tierCommissionType = 'fixed';
    public $tierCommissionValue = '';

    public $agentCommission = 0.5;
    public $customerCommission = 1.0;

    public function mount(): void
    {
        $user = auth()->user();
        if ($user && $user->hasAnyRole(['Super Admin', 'Agent'])) {
            $this->systemContext = 'both';
        } else {
            $this->systemContext = request()->routeIs('invoices.*') ? 'invoices' : 'transfers';
        }
        
        if (empty($this->activeTab)) {
            $this->activeTab = $this->systemContext === 'invoices' ? 'bill_payments' : 'dashboard';
        }

        // If a simple customer tries to access the transfers admin dashboard directly, abort.
        // Wait, the routes ensure only admins can hit /admin/dashboard, so that's covered by middleware.
        // Invoices is accessible to all via /invoices route.

        $this->calculateTotals();
        $this->loadRates();

        $enableSetting = \App\Models\Setting::where('key', 'enable_automated_commissions')->first();
        $this->enableAutomatedCommissions = $enableSetting ? filter_var($enableSetting->value, FILTER_VALIDATE_BOOLEAN) : true;

        $defaultSetting = \App\Models\Setting::where('key', 'default_commission_percentage')->first();
        $this->defaultCommission = $defaultSetting ? (float) $defaultSetting->value : 2.0;
        
        $agentSetting = \App\Models\Setting::where('key', 'agent_commission_percentage')->first();
        $this->agentCommission = $agentSetting ? (float) $agentSetting->value : 0.5;

        $customerSetting = \App\Models\Setting::where('key', 'customer_commission_percentage')->first();
        $this->customerCommission = $customerSetting ? (float) $customerSetting->value : 1.0;

        $this->calculateTotals();
    }

    public function updatedAmount(): void
    {
        $this->calculateTotals();
    }

    public function updatedManualFee(): void
    {
        if (!$this->enableAutomatedCommissions) {
            $this->calculateTotals();
        }
    }

    public function autoSyncRates(): void
    {
        // تم إيقاف التحديث التلقائي بناءً على طلب الإدارة للحفاظ على التسعير اليدوي
        /*
        $dbRate = \App\Models\ExchangeRate::first();
        // If rates haven't been updated in the last hour, sync them via Ajax
        if (!$dbRate || !$dbRate->updated_at || $dbRate->updated_at->diffInHours(\Carbon\Carbon::now()) >= 1) {
            $rateService = app(\App\Services\ExchangeRateService::class);
            $rateService->syncAllRates();
            $this->loadRates();
            $this->calculateTotals();
        }
        */
    }

    public function updatedSourceCurrency(): void
    {
        $this->calculateTotals();
    }

    public function updatedSearchQuery(): void
    {
        $this->resetPage();
    }

    public function updatedLedgerStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedLedgerDateFilter(): void
    {
        $this->resetPage();
    }

    public function updatedLedgerCurrencyFilter(): void
    {
        $this->resetPage();
    }



    public function updatedReceivedAmount(): void
    {
        $rateService = app(ExchangeRateService::class);
        $commissionService = app(CommissionCalculator::class);

        $this->exchange_rate = $rateService->rateForUser(auth()->user(), $this->source_currency, $this->target_currency);

        if (empty($this->received_amount) || !is_numeric($this->received_amount) || $this->received_amount <= 0) {
            $this->amount = 0.0;
            $this->commission = 0.0;
            $this->total_to_pay = 0.0;
            return;
        }

        if ($this->exchange_rate > 0) {
            $this->amount = round((float)$this->received_amount / $this->exchange_rate, 2);
        } else {
            $this->amount = 0;
        }

        if ($this->enableAutomatedCommissions) {
            $this->commission = $commissionService->calculate((float)$this->amount);
        } else {
            $this->commission = empty($this->manual_fee) ? 0.0 : (float)$this->manual_fee;
        }
        
        $this->total_to_pay = (float)$this->amount + $this->commission;
    }

    public function calculateTotals(): void
    {
        $rateService = app(ExchangeRateService::class);
        $commissionService = app(CommissionCalculator::class);

        // Always fetch the exchange rate regardless of amount
        $this->exchange_rate = $rateService->rateForUser(auth()->user(), $this->source_currency, $this->target_currency);

        if (empty($this->amount) || !is_numeric($this->amount) || $this->amount <= 0) {
            $this->commission = 0.0;
            $this->received_amount = 0.0;
            $this->total_to_pay = 0.0;
            return;
        }

        if ($this->enableAutomatedCommissions) {
            $this->commission = $commissionService->calculate((float)$this->amount);
        } else {
            $this->commission = empty($this->manual_fee) ? 0.0 : (float)$this->manual_fee;
        }
        
        $this->received_amount = ($this->target_currency === 'EGP')
            ? (float) round((float)$this->amount * $this->exchange_rate)
            : round((float)$this->amount * $this->exchange_rate, 2);
        $this->total_to_pay = (float)$this->amount + $this->commission;
    }

    // Load exchange rates for edit
    public function loadRates(): void
    {
        $rates = ExchangeRate::all();
        foreach ($rates as $r) {
            $this->adjustedRates[$r->id] = $r->rate;
        }
    }

    // Save adjusted rates
    public function updateRate(int $id): void
    {
        if (isset($this->adjustedRates[$id])) {
            $rate = ExchangeRate::find($id);
            if ($rate) {
                $rate->update([
                    'rate' => $this->adjustedRates[$id],
                    'updated_by' => auth()->user()->name
                ]);
                session()->flash('rate_success', 'تم تحديث سعر الصرف بنجاح.');
                $this->flashCustomRateReminder();
            }
        }
    }

    // Sync all rates from API
    public function syncExchangeRates(): void
    {
        $rateService = app(ExchangeRateService::class);
        $rateService->syncAllRates();
        
        $this->loadRates();
        session()->flash('rate_success', 'تم جلب وتحديث أحدث أسعار الصرف من السوق العالمي (ExchangeRate-API) بنجاح.');
        $this->flashCustomRateReminder();
    }

    /** After the general rate changes: customers with a fixed special Vodafone Cash rate are listed for review. */
    protected function flashCustomRateReminder(): void
    {
        $count = User::customVodafoneRatesToReview(app(ExchangeRateService::class)->generalVodafoneRate())->count();

        if ($count > 0) {
            session()->flash('rate_warning', __('messages.custom_rate_after_general_change', ['count' => $count]));
        }
    }

    // Submit a manual transfer
    public function submitManualTransfer(): void
    {
        $this->recipient_phone = \App\Support\RecipientPhone::normalize($this->recipient_phone);

        $this->validate([
            'recipient_name' => 'required|string|max:255',
            'recipient_phone' => ['required', 'string', \App\Support\RecipientPhone::RULE],
            'destination' => 'required|string|max:255',
            'address' => 'nullable|string',
            'notes' => 'nullable|string',
            'amount' => 'required|numeric|min:10',
            'source_currency' => 'required|string|in:TRY,USD,EUR',
            'target_currency' => 'required|string|in:EGP,TRY',
        ], ['recipient_phone.regex' => __('messages.recipient_phone_11_digits')]);

        $user = auth()->user();
        $totalToPay = $this->amount + $this->commission;
        
        $isAdmin = $user->hasRole('Super Admin') || $user->role === 'admin';
        
        $availableCredit = $user->has_unlimited_balance 
            ? PHP_FLOAT_MAX 
            : ($user->balance + $user->balance_limit);
            
        if (!$isAdmin) {
            if ($totalToPay > $availableCredit) {
                $this->addError('amount', 'رصيدك الحالي غير كافٍ لإتمام هذه الحوالة.');
                return;
            }
        }

        $codeGen = app(SecretCodeGenerator::class);
        $secretCode = $codeGen->generate();
        
        $transferNumber = 'RD' . time();

        DB::beginTransaction();
        try {
            $transfer = Transfer::create([
                'transfer_number' => $transferNumber,
                'user_id' => $user->id,
                'sender_name' => $this->sender_name ?: null,
                'sender_phone' => $this->sender_phone ?: null,
                'recipient_name' => $this->recipient_name,
                'recipient_phone' => $this->recipient_phone,
                'destination' => $this->destination,
                'address' => $this->address,
                'notes' => $this->notes,
                'amount' => $this->amount,
                'currency' => $this->source_currency,
                'target_currency' => $this->target_currency,
                'exchange_rate' => $this->exchange_rate,
                'received_amount' => $this->received_amount,
                'commission' => $this->commission,
                'net_amount' => $this->received_amount,
                'secret_code' => $secretCode,
                'status' => 'new',
                'created_by' => $user->id,
                'transferred_at' => Carbon::now(),
            ]);

            if (!$isAdmin) {
                $user->balance -= $totalToPay;
                $user->save();

                \App\Models\BalanceTransaction::create([
                    'user_id' => $user->id,
                    'admin_id' => auth()->id(),
                    'amount' => -$totalToPay,
                    'balance_before' => $user->balance + $totalToPay,
                    'balance_after' => $user->balance,
                    'type' => 'withdrawal',
                    'notes' => 'قيمة الحوالة ورسومها (رقم ' . $transferNumber . ')',
                ]);
            }
            
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to submit manual transfer: " . $e->getMessage());
            session()->flash('error', 'حدث خطأ أثناء حفظ الطلب.');
            return;
        }

        // Notify the creator (if it's an agent/admin)
        try {
            $transfer->creator->notify(new TransferStatusNotification($transfer, 'created'));
        } catch (\Exception $e) {
            Log::error("Failed to notify transfer creator: " . $e->getMessage());
        }

        // Notify all other admins who opted in for telegram alerts
        try {
            $admins = \App\Models\User::permission('receive_telegram_alerts')->where('id', '!=', auth()->id())->get();
            foreach ($admins as $admin) {
                $admin->notify(new TransferStatusNotification($transfer, 'created'));
            }
        } catch (\Exception $e) {
            Log::error("Failed to notify admins: " . $e->getMessage());
        }

        // Notify recipient on WhatsApp
        try {
            app(\App\Services\WhatsApp\RecipientWhatsAppService::class)->sendTransferMessage($transfer);
        } catch (\Exception $e) {
            Log::error("Failed to notify recipient on WhatsApp: " . $e->getMessage());
        }

        // Show receipt modal
        $this->viewReceipt($transfer->id);

        // Reset fields
        $this->reset(['sender_name', 'sender_phone', 'recipient_name', 'recipient_phone', 'address', 'notes', 'amount']);
        $this->destination = 'جميع المحافظات - فودافون مباشر';
        $this->calculateTotals();

        session()->flash('transfer_success', 'تم إنشاء الحوالة رقم ' . $transferNumber . ' بنجاح.');
    }

    public function rejectRequest(int $id, string $notes): void
    {
        $transfer = Transfer::findOrFail($id);
        
        if ($transfer->status === 'rejected') {
            session()->flash('error', 'هذه الحوالة تم رفضها مسبقاً.');
            return;
        }
        
        DB::beginTransaction();
        try {
            $transfer->update([
                'status' => 'rejected',
                'admin_notes' => $notes ?: 'تم الرفض من قبل المسؤول.'
            ]);

            // Refund user balance if applicable
            if ($transfer->user_id && $transfer->user) {
                $transferUserIsAdmin = $transfer->user->hasRole('Super Admin') || $transfer->user->role === 'admin';
                if (!$transferUserIsAdmin) {
                    // Refund = amount + commission (total_to_pay)
                    $refundAmount = $transfer->amount + $transfer->commission;
                    $transfer->user->balance += $refundAmount;
                    $transfer->user->save();

                    \App\Models\BalanceTransaction::create([
                        'user_id' => $transfer->user->id,
                        'admin_id' => auth()->id(),
                        'amount' => $refundAmount,
                        'balance_before' => $transfer->user->balance - $refundAmount,
                        'balance_after' => $transfer->user->balance,
                        'type' => 'deposit',
                        'notes' => 'استرداد قيمة حوالة مرفوضة (رقم ' . $transfer->transfer_number . ')',
                    ]);
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to reject transfer and refund balance: " . $e->getMessage());
            session()->flash('error', 'حدث خطأ أثناء رفض الطلب.');
            return;
        }

        // Notify client
        try {
            if ($transfer->user_id) {
                $transfer->user->notify(new TransferStatusNotification($transfer, 'rejected'));
            }
        } catch (\Exception $e) {
            Log::error("Failed to notify user on transfer rejection: " . $e->getMessage());
        }

        session()->flash('request_success', 'تم رفض الطلب بنجاح.');
    }

    public function deleteTransfer(int $id): void
    {
        try {
            $transfer = Transfer::findOrFail($id);
            $transfer->delete();
            session()->flash('transfer_success', 'تم حذف الحوالة (رقم '.$transfer->transfer_number.') بنجاح وتم نقلها لسلة المهملات.');
        } catch (\Exception $e) {
            Log::error("Failed to delete transfer: " . $e->getMessage());
            session()->flash('transfer_error', 'حدث خطأ أثناء محاولة حذف الحوالة.');
        }
    }

    // Pay / Pay-out transfer (صرف الحوالة)
    public function payTransfer(int $id): void
    {
        $transfer = Transfer::findOrFail($id);
        if ($transfer->status !== 'new' && $transfer->status !== 'pending') {
            return;
        }

        // If it's a customer request (pending), lock in the financial data before paying out
        if ($transfer->status === 'pending') {
            $rateService = app(ExchangeRateService::class);
            $commissionService = app(CommissionCalculator::class);
            
            $rate = $rateService->getRate($transfer->currency, 'EGP');
            $commission = $commissionService->calculate((float) $transfer->amount);
            $received = (float) round((float)$transfer->amount * $rate);
            
            $codeGen = app(SecretCodeGenerator::class);
            
            $transfer->update([
                'target_currency' => 'EGP',
                'exchange_rate' => $rate,
                'received_amount' => $received,
                'commission' => $commission,
                'net_amount' => $received,
                'secret_code' => $transfer->secret_code ?? $codeGen->generate(),
                'admin_notes' => 'تم التسليم مباشرة للعميل',
            ]);
        }

        $transfer->update([
            'status' => 'received',
            'paid_by' => auth()->id(),
            'delivered_at' => Carbon::now(),
        ]);

        // Notify client and admin
        try {
            if ($transfer->user_id) {
                $transfer->user->notify(new TransferStatusNotification($transfer, 'paid'));
            }
            // Notify the admin who processed the payment
            if (auth()->check()) {
                auth()->user()->notify(new TransferStatusNotification($transfer, 'paid'));
            }
        } catch (\Exception $e) {
            Log::error("Failed to notify on transfer pay: " . $e->getMessage());
        }

        $this->dispatch('transfer-paid');
        session()->flash('ledger_success', 'تم وصل الاستلام وتسليم الحوالة بنجاح.');
        
        // Show receipt
        $this->viewReceipt($transfer->id);
    }

    public function undoTransfer(int $id): void
    {
        $transfer = Transfer::findOrFail($id);
        
        if ($transfer->status !== 'received') {
            session()->flash('error', 'لا يمكن التراجع إلا عن الحوالات المصروفة.');
            return;
        }

        try {
            $previousStatus = $transfer->created_by ? 'new' : 'pending';

            $transfer->update([
                'status' => $previousStatus,
                'undone_by' => auth()->id(),
                'undone_at' => \Carbon\Carbon::now(),
                'paid_by' => null,
                'delivered_at' => null,
                'admin_notes' => 'تم التراجع عن التسليم بواسطة ' . auth()->user()->name,
            ]);

            $this->dispatch('transfer-undone');
            session()->flash('ledger_success', 'تم التراجع عن صرف الحوالة وإعادتها لقيد الانتظار بنجاح.');
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to undo transfer: " . $e->getMessage());
            session()->flash('error', 'حدث خطأ أثناء محاولة التراجع.');
        }
    }

    /** «عرض سجل الطلبات» in the SIM order confirmation window */
    #[On('sim-show-orders')]
    public function showSimOrders(): void
    {
        $this->activeTab = 'sim_orders';
    }

    /** «فتح «الوكالات»» from a user's edit form in «إدارة المستخدمين» */
    #[On('open-agencies')]
    public function showAgencies(): void
    {
        $this->activeTab = 'agencies';
    }

    #[On('open-transfer-receipt')]
    public function handleOpenTransferReceipt($id)
    {
        $this->activeTab = 'ledger';
        $this->viewReceipt((int) $id);
    }

    // View Receipt in new tab
    public function viewReceipt(int $id): void
    {
        $this->selectedTransfer = Transfer::findOrFail($id);
        $receiptService = app(ReceiptService::class);
        $url = $receiptService->generatePdf($this->selectedTransfer);
        
        $this->js("window.open('{$url}', '_blank');");
    }

    // Logout
    public function logout(Logout $logout): void
    {
        $this->redirect($logout(), navigate: true);
    }

    // Commissions
    public function toggleAutomatedCommissions(): void
    {
        $this->enableAutomatedCommissions = !$this->enableAutomatedCommissions;
        \App\Models\Setting::updateOrCreate(
            ['key' => 'enable_automated_commissions'],
            ['value' => $this->enableAutomatedCommissions ? 'true' : 'false']
        );
        $this->calculateTotals();
        session()->flash('commission_success', 'تم تحديث حالة العمولات الآلية بنجاح.');
    }

    public function saveDefaultCommission(): void
    {
        $this->validate(['defaultCommission' => 'required|numeric|min:0']);
        \App\Models\Setting::updateOrCreate(
            ['key' => 'default_commission_percentage'],
            ['value' => (string) $this->defaultCommission]
        );
        session()->flash('commission_success', 'تم حفظ النسبة الافتراضية للعمولات بنجاح.');
    }

    public function saveRoleCommissions(): void
    {
        $this->validate([
            'agentCommission' => 'required|numeric|min:0',
            'customerCommission' => 'required|numeric|min:0',
        ]);

        \App\Models\Setting::updateOrCreate(
            ['key' => 'agent_commission_percentage'],
            ['value' => (string) $this->agentCommission]
        );

        \App\Models\Setting::updateOrCreate(
            ['key' => 'customer_commission_percentage'],
            ['value' => (string) $this->customerCommission]
        );

        session()->flash('commission_success', 'تم حفظ نسب العمولات الخاصة بالصلاحيات بنجاح.');
    }

    public function saveTier(): void
    {
        $this->validate([
            'tierMinAmount' => 'required|numeric|min:0',
            'tierMaxAmount' => 'required|numeric|gt:tierMinAmount',
            'tierTargetRole' => 'required|in:all,agent,customer',
            'tierCommissionType' => 'required|in:fixed,percentage',
            'tierCommissionValue' => 'required|numeric|min:0',
        ]);

        CommissionTier::create([
            'min_amount' => $this->tierMinAmount,
            'max_amount' => $this->tierMaxAmount,
            'target_role' => $this->tierTargetRole,
            'commission_type' => $this->tierCommissionType,
            'commission_value' => $this->tierCommissionValue,
            'status' => 'active',
        ]);

        $this->reset(['tierMinAmount', 'tierMaxAmount', 'tierTargetRole', 'tierCommissionType', 'tierCommissionValue']);
        session()->flash('commission_success', 'تم إضافة شريحة العمولة بنجاح.');
    }

    public function deleteTier(int $id): void
    {
        CommissionTier::findOrFail($id)->delete();
        session()->flash('commission_success', 'تم حذف الشريحة بنجاح.');
    }

    // Render component
    public function render()
    {
        // Calculate ledger stats (for cards)
        $user = auth()->user();
        $isAdmin = $user->hasRole('Super Admin') || $user->role === 'admin';

        $statsQuery = Transfer::where('status', 'received');
        if (!$isAdmin) {
            $statsQuery->where('user_id', $user->id);
        }

        $totalTrySent = (clone $statsQuery)->where('currency', 'TRY')->sum('amount');
        $totalUsdSent = (clone $statsQuery)->where('currency', 'USD')->sum('amount');
        $totalEurSent = (clone $statsQuery)->where('currency', 'EUR')->sum('amount');
        
        // Equiv EGP (مقوم) - all paid transfers received amount in EGP
        $totalEgpPaid = (clone $statsQuery)->where('target_currency', 'EGP')->sum('received_amount');

        // Total Commissions in TRY
        $totalCommissions = (clone $statsQuery)->where('currency', 'TRY')->sum('commission');

        // Incoming customer requests (pending or received requests from customers)
        $requestsQuery = Transfer::with('user')->where(function ($q) {
            $q->where('status', 'pending')
              ->orWhereNull('created_by');
        });
        if (!$isAdmin) {
            $requestsQuery->where('user_id', $user->id);
        }
        $incomingRequests = $requestsQuery->latest()->paginate(10, ['*'], 'requests_page');

        // Ledger list with filters
        $ledgerQuery = Transfer::with(['creator']);
        if (!$isAdmin) {
            $ledgerQuery->where('user_id', $user->id);
        }

        if (!empty($this->searchQuery)) {
            $q = '%' . $this->searchQuery . '%';
            $ledgerQuery->where(function ($sub) use ($q) {
                $sub->where('transfer_number', 'like', $q)
                    ->orWhere('sender_name', 'like', $q)
                    ->orWhere('sender_phone', 'like', $q)
                    ->orWhere('recipient_name', 'like', $q)
                    ->orWhere('recipient_phone', 'like', $q)
                    ->orWhere('secret_code', 'like', $q)
                    ->orWhereHas('creator', function ($creatorQuery) use ($q) {
                        $creatorQuery->where('name', 'like', $q)
                                     ->orWhere('phone', 'like', $q);
                    })
                    ->orWhereHas('user', function ($userQuery) use ($q) {
                        $userQuery->where('name', 'like', $q)
                                  ->orWhere('phone', 'like', $q);
                    });
            });
        }

        if ($this->ledgerStatusFilter !== 'all') {
            // Handle multiple statuses mapping if needed, e.g., paid -> received
            $statusMap = [
                'paid' => 'received',
                'cancelled' => 'rejected'
            ];
            $filterStatus = $statusMap[$this->ledgerStatusFilter] ?? $this->ledgerStatusFilter;
            $ledgerQuery->where('status', $filterStatus);
        }

        if ($this->ledgerCurrencyFilter !== 'all') {
            $ledgerQuery->where('currency', $this->ledgerCurrencyFilter);
        }

        if ($this->ledgerDateFilter !== 'all') {
            $now = now();
            if ($this->ledgerDateFilter === 'today') {
                $ledgerQuery->whereDate('created_at', $now->toDateString());
            } elseif ($this->ledgerDateFilter === 'this_week') {
                $ledgerQuery->whereBetween('created_at', [$now->startOfWeek()->toDateTimeString(), $now->endOfWeek()->toDateTimeString()]);
            } elseif ($this->ledgerDateFilter === 'this_month') {
                $ledgerQuery->whereMonth('created_at', $now->month)->whereYear('created_at', $now->year);
            }
        }

        $transfers = $ledgerQuery->latest()->paginate(10);

        // Exchange Rates
        $exchangeRates = ExchangeRate::all();

        // Special Vodafone Cash rates that were set on another general rate (reminder for user managers)
        $customRatesToReview = $user->can('manage_users')
            ? User::customVodafoneRatesToReview(app(ExchangeRateService::class)->generalVodafoneRate())
            : collect();

        // Commissions
        $commissionTiers = CommissionTier::orderBy('min_amount')->get();

        // SIM orders waiting for activation (sidebar badge for SIM managers)
        $simPendingCount = $user->can('manage_sims')
            ? \App\Models\SimOrder::where('status', \App\Models\SimOrder::STATUS_PENDING)->count()
            : 0;

        return view('livewire.admin.admin-dashboard', compact(
            'totalTrySent',
            'totalUsdSent',
            'totalEurSent',
            'totalEgpPaid',
            'totalCommissions',
            'incomingRequests',
            'transfers',
            'exchangeRates',
            'customRatesToReview',
            'commissionTiers',
            'simPendingCount'
        ));
    }
}
