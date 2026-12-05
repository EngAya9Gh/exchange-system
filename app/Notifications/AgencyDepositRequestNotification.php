<?php

namespace App\Notifications;

use App\Models\DepositRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** To an agency owner: one of his users asked for balance («طلب شحن رصيد»); approved from «لوحة الوكالة». */
class AgencyDepositRequestNotification extends Notification
{
    use Queueable;

    public function __construct(public DepositRequest $request)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $user = $this->request->user;

        return [
            'type' => 'agency_deposit_request',
            'deposit_request_id' => $this->request->id,
            'title' => __('messages.agency_deposit_notify_title'),
            'message' => __('messages.agency_deposit_notify_message', [
                'name' => $user?->name ?? '—',
                'amount' => number_format((float) $this->request->amount, 2),
                'method' => $this->request->method,
            ]),
            'url' => route('agency.users', ['tab' => 'deposits']),
            'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        ];
    }
}
