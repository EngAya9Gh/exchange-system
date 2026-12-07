<?php

namespace App\Livewire\Admin;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\WebPushService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «إرسال إشعار» (2026-12-07): news, offers or a notice to the phones of our customers who accepted notifications
 * (WebPushService::ourCustomers — never an agency's users), or a trial on the sender's own devices first.
 * Our main admin only.
 */
class PushBroadcast extends Component
{
    public const AUDIENCE_CUSTOMERS = 'customers';
    public const AUDIENCE_ME = 'me';

    /** Seconds between two sends to all customers (a double click sends once) */
    public const PAUSE = 120;

    public string $title = '';
    public string $body = '';
    public string $link = '';
    public string $audience = self::AUDIENCE_CUSTOMERS;

    #[Locked]
    public ?string $result = null;

    public function mount(): void
    {
        abort_unless($this->allowed(), 403);
    }

    protected function allowed(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Admin');
    }

    public function send(WebPushService $push): void
    {
        abort_unless($this->allowed(), 403);
        $this->result = null;

        $this->validate([
            'title' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:180'],
            'link' => ['nullable', 'string', 'max:500'],
            'audience' => ['required', Rule::in([self::AUDIENCE_CUSTOMERS, self::AUDIENCE_ME])],
        ], [], [
            'title' => __('messages.push_title_label'),
            'body' => __('messages.push_body_label'),
        ]);

        $url = WebPushService::ourUrl($this->link);
        if ($url === null) {
            $this->addError('link', __('messages.push_link_invalid'));
            return;
        }

        $toAll = $this->audience === self::AUDIENCE_CUSTOMERS;
        $key = 'push-broadcast:' . auth()->id();
        if ($toAll && RateLimiter::tooManyAttempts($key, 1)) {
            $this->addError('title', __('messages.push_too_fast'));
            return;
        }

        $users = $toAll ? WebPushService::ourCustomers() : User::query()->whereKey(auth()->id());
        $sent = $push->broadcast($users, $this->title, $this->body, $url);

        if ($toAll) {
            RateLimiter::hit($key, self::PAUSE);
            Log::info('Push broadcast to our customers', ['by' => auth()->id(), 'devices' => $sent, 'title' => $this->title]);
            $this->reset('title', 'body', 'link');
        }

        $this->result = $sent > 0 || $toAll
            ? __('messages.push_sent_result', ['count' => $sent])
            : __('messages.push_none_me');
    }

    public function render()
    {
        return view('livewire.admin.push-broadcast', [
            'customers' => WebPushService::ourCustomers()->count(),
            'devices' => PushSubscription::query()->whereIn('user_id', WebPushService::ourCustomers()->select('users.id'))->count(),
            'myDevices' => auth()->user()->pushSubscriptions()->count(),
        ]);
    }
}
