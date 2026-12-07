<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** To our team: a visitor registered («إنشاء حساب»); his account is view only until activated. */
class NewViewOnlyAccountNotification extends Notification
{
    use Queueable;

    public function __construct(public User $account)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'view_only_account',
            'user_id' => $this->account->id,
            'title' => __('messages.view_only_notify_title'),
            'message' => __('messages.view_only_notify_message', ['name' => $this->account->name, 'email' => $this->account->email, 'phone' => $this->account->phone ?: '—']),
            'url' => route('admin.dashboard', ['activeTab' => 'users']),
            'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
        ];
    }
}
