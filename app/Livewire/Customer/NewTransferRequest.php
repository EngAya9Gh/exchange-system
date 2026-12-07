<?php

declare(strict_types=1);

namespace App\Livewire\Customer;

use App\Models\Transfer;
use App\Models\User;
use App\Notifications\NewTransferRequestNotification;
use App\Services\CommissionCalculator;
use App\Services\ExchangeRateService;
use App\Services\SecretCodeGenerator;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class NewTransferRequest extends Component
{
    public $sender_name = '';
    public $sender_phone = '';
    public $destination = 'جميع المحافظات - فودافون مباشر';
    public $address = '';
    public $notes = '';
    public $recipient_name = '';
    public $recipient_phone = '';
    public $amount = 0;
    public $currency = 'TRY';

    // Computed values
    public $exchange_rate = 0.0;
    public $commission = 0.0;
    public $received_amount = 0.0;
    public $total_to_pay = 0.0;

    public function mount(): void
    {
        $this->calculateTotals();
    }

    public function autoSyncRates(): void
    {
        // تم إيقاف التحديث التلقائي بناءً على طلب الإدارة للحفاظ على التسعير اليدوي
        /*
        $dbRate = \App\Models\ExchangeRate::first();
        // If there are no rates or the last update was more than 1 hour ago
        if (!$dbRate || !$dbRate->updated_at || $dbRate->updated_at->diffInHours(\Carbon\Carbon::now()) >= 1) {
            $rateService = app(ExchangeRateService::class);
            $rateService->syncAllRates();
            $this->calculateTotals();
        }
        */
    }


    public function updatedAmount(): void
    {
        $this->calculateTotals();
    }

    public function updatedReceivedAmount(): void
    {
        $rateService = app(ExchangeRateService::class);
        $commissionService = app(CommissionCalculator::class);

        // The customer's special Vodafone Cash rate if the admin set one, else the general rate
        $this->exchange_rate = $rateService->rateForUser(auth()->user(), $this->currency, 'EGP');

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

        $this->commission = $commissionService->calculate((float)$this->amount);
        $this->total_to_pay = (float)$this->amount + $this->commission;
    }

    public function updatedCurrency(): void
    {
        $this->calculateTotals();
    }

    public function calculateTotals(): void
    {
        $rateService = app(ExchangeRateService::class);
        $commissionService = app(CommissionCalculator::class);

        // The customer's special Vodafone Cash rate if the admin set one, else the general rate
        $this->exchange_rate = $rateService->rateForUser(auth()->user(), $this->currency, 'EGP');

        if (empty($this->amount) || !is_numeric($this->amount) || $this->amount <= 0) {
            $this->commission = 0.0;
            $this->received_amount = 0.0;
            $this->total_to_pay = 0.0;
            return;
        }

        $this->commission = $commissionService->calculate((float)$this->amount);
        
        $this->received_amount = (float) round((float)$this->amount * $this->exchange_rate);
        $this->total_to_pay = (float)$this->amount + $this->commission;
    }

    public function submitRequest(): void
    {
        // «للاطلاع فقط»: the form and the rates are shown, no transfer is sent
        if (auth()->user()?->isViewOnly()) {
            $this->addError('amount', __('messages.view_only_blocked'));
            return;
        }

        $this->recipient_phone = \App\Support\RecipientPhone::normalize($this->recipient_phone);

        $this->validate([
            'recipient_name' => 'required|string|max:255',
            'recipient_phone' => ['required', 'string', \App\Support\RecipientPhone::RULE],
            'destination' => 'required|string|max:255',
            'address' => 'nullable|string',
            'notes' => 'nullable|string',
            'amount' => 'required|numeric|min:10',
            'currency' => 'required|string|in:TRY,USD,EUR',
        ], [
            'recipient_name.required' => 'يرجى إدخال اسم المستفيد.',
            'recipient_phone.required' => 'يرجى إدخال رقم هاتف المستفيد.',
            'recipient_phone.regex' => __('messages.recipient_phone_11_digits'),
            'amount.min' => 'يجب ألا يقل مبلغ التحويل عن 10.',
        ]);

        $this->calculateTotals();

        $user = auth()->user();
        
        $availableCredit = $user->has_unlimited_balance 
            ? PHP_FLOAT_MAX 
            : ($user->balance + $user->balance_limit);

        if ($this->total_to_pay > $availableCredit) {
            $this->addError('amount', 'من فضلك قم بتعزيز الرصيد لتتمكن من إتمام هذه الحوالة.');
            return;
        }

        $codeGen = app(SecretCodeGenerator::class);
        $secretCode = $codeGen->generate();

        DB::beginTransaction();
        try {
            $transferNumber = 'RD' . time() . rand(100, 999);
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
                'currency' => $this->currency,
                'target_currency' => 'EGP',
                'exchange_rate' => $this->exchange_rate,
                'commission' => $this->commission,
                'received_amount' => $this->received_amount,
                'net_amount' => $this->received_amount,
                'secret_code' => $secretCode,
                'status' => 'received',
                'transferred_at' => Carbon::now(),
                'delivered_at' => Carbon::now(),
                'admin_notes' => 'مقبول تلقائياً',
            ]);

            // Deduct from user balance
            $user->balance -= $this->total_to_pay;
            $user->save();

            \App\Models\BalanceTransaction::create([
                'user_id' => $user->id,
                'admin_id' => $user->id,
                'amount' => -$this->total_to_pay,
                'balance_before' => $user->balance + $this->total_to_pay,
                'balance_after' => $user->balance,
                'type' => 'withdrawal',
                'notes' => 'قيمة الحوالة ورسومها (رقم ' . $transferNumber . ')',
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Illuminate\Support\Facades\Log::error("Transfer Error: " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
            session()->flash('error', 'حدث خطأ أثناء معالجة الطلب. يرجى المحاولة لاحقاً.');
            return;
        }

        // Notify admins who opted in for telegram alerts
        try {
            $admins = User::permission('receive_telegram_alerts')->get();
            foreach ($admins as $admin) {
                $admin->notify(new NewTransferRequestNotification($transfer));
            }
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to send telegram notification: " . $e->getMessage());
        }

        // Send WhatsApp notification to recipient
        try {
            app(\App\Services\WhatsApp\RecipientWhatsAppService::class)->sendTransferMessage($transfer);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to send WhatsApp to recipient: " . $e->getMessage());
        }

        $this->reset(['sender_name', 'sender_phone', 'recipient_name', 'recipient_phone', 'destination', 'address', 'notes', 'amount']);
        $this->calculateTotals();

        session()->flash('success', 'تم إرسال وقبول طلب التحويل بنجاح!');
        $this->dispatch('request-created');
        $this->js("window.open('/receipts/{$transferNumber}', '_blank');");
    }

    public function render()
    {
        return view('livewire.customer.new-transfer-request');
    }
}
