<?php

namespace App\Livewire\Customer;

use App\Models\Agency;
use App\Models\DepositRequest;
use App\Notifications\AgencyDepositRequestNotification;
use App\Support\Brand;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * «إضافة رصيد»: the customer says how much he sent and through which account, then sends the receipt on WhatsApp.
 *  - our customers (an agency owner too) pay our accounts and the request comes to us;
 *  - an agency's users pay their agency: its own payment methods and WhatsApp, and the request goes to the agency,
 *    which approves it from «لوحة الوكالة» (the amount moves from the agent's balance to the user's).
 */
class DepositFunds extends Component
{
    public $amount;
    public $method = 'sham';

    /** Our accounts */
    public const OUR_METHODS = [
        'sham' => [
            'name' => 'شام كاش',
            'logo' => 'sham.jpg',
            'details' => "عبد القادر العبد1\nالباركود: ef2dc825e5aa96bdb04c54499b9e1ff1",
        ],
        'uption' => [
            'name' => 'بنك ايش',
            'logo' => 'uption.png',
            'details' => "TR61 0006 4000 0011 0092 9912 59\nABDULKADER ALABD",
        ],
        // Instead of «تواصل» (2026-12-07); old requests keep the key twasul and still read «تواصل»
        'orbit' => [
            'name' => 'أوربت للاعتمادات المالية',
            'logo' => 'orbit.png',
            'details' => "باسم الهنداوي\nالرقم: 1922",
        ],
    ];

    public function mount(): void
    {
        $this->method = (string) array_key_first($this->methods());
    }

    /** The agency this user pays (an agency's users only; its owner pays us like any customer) */
    protected function depositAgency(): ?Agency
    {
        $user = auth()->user();

        return $user?->isAgencyMember() ? $user->agency : null;
    }

    /** @return array<string, array{name: string, logo: ?string, details: string}> */
    protected function methods(): array
    {
        $agency = $this->depositAgency();
        if (!$agency) {
            return self::OUR_METHODS;
        }

        $methods = [];
        foreach ($agency->paymentMethods() as $i => $method) {
            $methods['a' . $i] = ['name' => $method['name'], 'logo' => $method['logo'], 'details' => $method['details']];
        }

        // The agency set no methods yet: the request still reaches it, and the user talks to it on WhatsApp
        return $methods ?: ['agency' => ['name' => __('messages.agency_deposit_contact_method'), 'logo' => null, 'details' => '+' . $agency->whatsapp]];
    }

    public function submit()
    {
        // «للاطلاع فقط»: no money is sent to us for an account our team has not activated
        if (auth()->user()?->isViewOnly()) {
            $this->addError('amount', __('messages.view_only_blocked'));
            return;
        }

        $methods = $this->methods();
        $this->validate([
            'amount' => 'required|numeric|min:1',
            'method' => ['required', Rule::in(array_keys($methods))],
        ], [
            'amount.required' => 'الرجاء إدخال المبلغ المحول.',
            'amount.min' => 'المبلغ يجب أن يكون أكبر من الصفر.',
        ]);

        $agency = $this->depositAgency();
        $methodName = $methods[$this->method]['name'];

        $req = DepositRequest::create([
            'user_id' => auth()->id(),
            'agency_id' => $agency?->id,
            // Our methods keep their key (sham/uption/orbit, formerly twasul); an agency's method is kept by its name
            'amount' => $this->amount,
            'method' => $agency ? $methodName : $this->method,
            'receipt_image' => null,
            'status' => 'pending',
        ]);

        if ($agency?->owner) {
            try {
                $agency->owner->notify(new AgencyDepositRequestNotification($req));
            } catch (\Throwable $e) {
                Log::warning('Agency deposit notification failed: ' . $e->getMessage(), ['request' => $req->id]);
            }
        }

        $text = "مرحباً، لقد قمت بتقديم طلب شحن برقم #{$req->id}\nالمبلغ: {$this->amount} TRY\nعبر: {$methodName}\nمرفق لكم صورة الإشعار البنكي:";
        // The receipt goes to whoever receives the money: the agency, or us (an agency owner pays us)
        $whatsapp = $agency ? Brand::whatsapp($agency, false) : Brand::DEFAULT_WHATSAPP;
        $url = 'https://wa.me/' . $whatsapp . '?text=' . urlencode($text);

        $this->reset(['amount']);
        $this->method = (string) array_key_first($methods);

        session()->flash('success_message', 'تم استلام طلبك بنجاح! سيتم فتح واتساب الآن لإرسال صورة الإشعار...');
        $this->js('window.open(' . json_encode($url, JSON_UNESCAPED_SLASHES) . ", '_blank')");
    }

    public function render()
    {
        return view('livewire.customer.deposit-funds', [
            'methods' => $this->methods(),
            'depositAgency' => $this->depositAgency(),
        ]);
    }
}
