<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Transfer;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Channels\TelegramChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewTransferRequestNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Transfer $transfer
    ) {}

    public function via(mixed $notifiable): array
    {
        $channels = ['database', TelegramChannel::class];
        
        // Don't send to admin's personal WhatsApp, they already get it in Telegram
        $isAdmin = $notifiable->hasRole('Super Admin') || $notifiable->role === 'admin';
        if (!empty($notifiable->phone) && !$isAdmin) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    public function toArray(mixed $notifiable): array
    {
        return [
            'title' => 'طلب حوالة جديد',
            'message' => "طلب تحويل جديد بمبلغ {$this->transfer->amount} {$this->transfer->currency} من {$this->transfer->user->name}.",
            'request_id' => $this->transfer->id,
            'status' => 'received',
            'icon' => 'M5 13l4 4L19 7', // Check icon
        ];
    }

    public function toWhatsApp(mixed $notifiable): array
    {
        $receivedAmountFormatted = (string) (int) round((float) $this->transfer->received_amount);
        $sourceAmountFormatted = (fmod((float) $this->transfer->amount, 1) === 0.0)
            ? (string) (int) $this->transfer->amount
            : (string) (float) $this->transfer->amount;

        $message = "🔔 *طلب حوالة جديد (مقبول)*\n\n";
        $message .= "الزبون: {$this->transfer->user->name}\n";
        $message .= "المبلغ المطلوب: {$sourceAmountFormatted} {$this->transfer->currency}\n";
        $message .= "سعر الصرف: {$this->transfer->exchange_rate}\n";
        $message .= "المبلغ المستلم: {$receivedAmountFormatted} EGP\n";
        $message .= "اسم المستفيد: {$this->transfer->recipient_name}\n";
        $message .= "📱 *رقم فودافون كاش*: {$this->transfer->recipient_phone}\n\n";
        $message .= "يمكنك نسخ الرقم أعلاه وتنفيذ التحويل مباشرة.";

        return [
            'to' => $notifiable->phone ?? '+963991239487',
            'message' => $message,
        ];
    }

    public function toTelegram(mixed $notifiable): array
    {
        // Only send to the admin group once (check if this is the first admin to avoid duplicates)
        $firstAdmin = \App\Models\User::where('role', 'admin')->orderBy('id')->first();
        $isFirstAdmin = $firstAdmin && $notifiable->id === $firstAdmin->id;

        $to = env('TELEGRAM_ADMIN_GROUP_ID');
        
        // If no group ID is configured, send to the admin's private chat
        if (empty($to)) {
            $to = $notifiable->telegram_chat_id;
            $isFirstAdmin = true; // Send to their private chat
        }

        if (empty($to) || !$isFirstAdmin) {
            return [];
        }

        $receivedAmountFormatted = (string) (int) round((float) $this->transfer->received_amount);
        $sourceAmountFormatted = (fmod((float) $this->transfer->amount, 1) === 0.0)
            ? (string) (int) $this->transfer->amount
            : (string) (float) $this->transfer->amount;

        $message = "🔔 *طلب حوالة جديد (مقبول)*\n\n";
        $message .= "الزبون: {$this->transfer->user->name}\n";
        $message .= "المبلغ المطلوب: {$sourceAmountFormatted} {$this->transfer->currency}\n";
        $message .= "سعر الصرف: {$this->transfer->exchange_rate}\n";
        $message .= "المبلغ المستلم: {$receivedAmountFormatted} EGP\n";
        $message .= "اسم المستفيد: {$this->transfer->recipient_name}\n";
        $message .= "📱 *رقم المستفيد*: `{$this->transfer->recipient_phone}`\n";

        $flags = ['TRY' => '🇹🇷', 'USD' => '🇺🇸', 'EUR' => '🇪🇺', 'EGP' => '🇪🇬'];
        $targetFlag = $flags[$this->transfer->target_currency] ?? '🇪🇬';
        
        $senderName = $this->transfer->user->name ?? 'غير محدد';
        $groupText = "👤 *{$senderName}*\n";
        if ($this->transfer->recipient_phone) {
            $groupText .= "```{$this->transfer->recipient_phone}```\n";
        }
        $groupText .= "*{$receivedAmountFormatted} {$this->transfer->target_currency}* {$targetFlag}";
        if ($groupAgency = \App\Support\Brand::of($this->transfer->user)) {
            $groupText .= "\n🏷️ الوكالة: {$groupAgency->name}"; // an agency user's transfer, told apart in our group
        }

        return [
            'to' => $to,
            'text' => $message,
            'forward_to_whatsapp' => true,
            'group_text' => $groupText,
            'skip_telegram_send' => true, // Temporarily suspended per user request
            'reply_markup' => [
                'inline_keyboard' => [
                    [
                        ['text' => '🟢 قبول وإصدار إيصال', 'callback_data' => "approve_transfer_{$this->transfer->id}"]
                    ],
                    [
                        ['text' => '🔴 رفض الطلب', 'callback_data' => "reject_transfer_{$this->transfer->id}"]
                    ]
                ]
            ],
            'extra_messages' => [
                ['text' => "{$this->transfer->recipient_phone}"]
            ]
        ];
    }
}
