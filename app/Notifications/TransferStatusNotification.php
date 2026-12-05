<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\Channels\TelegramChannel;
use App\Models\Transfer;
use App\Services\ReceiptService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TransferStatusNotification extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        protected Transfer $transfer,
        protected string $statusType
    ) {
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    //
    public function via(mixed $notifiable): array
    {
        $channels = ['database', TelegramChannel::class];
        
        $isAdmin = method_exists($notifiable, 'hasRole') && ($notifiable->hasRole('Super Admin') || $notifiable->role === 'admin');
        
        // Admins get WA notifications via the Group forwarder in TelegramChannel.
        // Customers and Agents get personal WA notifications via WhatsAppChannel.
        if (!$isAdmin) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(mixed $notifiable): array
    {
        $title = '';
        $message = '';
        $icon = '';

        if ($this->statusType === 'created') {
            $title = 'حوالة مالية جديدة';
            $message = "تم تسجيل حوالة جديدة برقم {$this->transfer->transfer_number}.";
            $icon = 'M12 6v6m0 0v6m0-6h6m-6 0H6'; // Plus icon
        } elseif ($this->statusType === 'paid') {
            $title = 'تم تسليم الحوالة';
            $message = "تم تسليم الحوالة رقم {$this->transfer->transfer_number} للمستفيد.";
            $icon = 'M5 13l4 4L19 7'; // Check icon
        } elseif ($this->statusType === 'cancelled' || $this->statusType === 'rejected') {
            $title = $this->statusType === 'rejected' ? 'تم رفض الحوالة' : 'إلغاء حوالة';
            $message = $this->statusType === 'rejected' ? "تم رفض الحوالة رقم {$this->transfer->transfer_number}." : "تم إلغاء الحوالة رقم {$this->transfer->transfer_number}.";
            if ($this->transfer->admin_notes && $this->statusType === 'rejected') {
                $message .= "\nالسبب: " . $this->transfer->admin_notes;
            }
            $icon = 'M6 18L18 6M6 6l12 12'; // X icon
        }

        return [
            'title' => $title,
            'message' => $message,
            'transfer_id' => $this->transfer->id,
            'transfer_number' => $this->transfer->transfer_number,
            'status' => $this->statusType,
            'icon' => $icon,
        ];
    }

    /**
     * Send message payload for WhatsApp.
     */
    public function toWhatsApp(mixed $notifiable): array
    {
        $message = "";
        $media = null;

        // Fetch relationship if not loaded
        $branchName = $this->transfer->branch ? $this->transfer->branch->name : 'غير محدد';

        $receivedAmountFormatted = (string) (int) round((float) $this->transfer->received_amount);
        $sourceAmountFormatted = (fmod((float) $this->transfer->amount, 1) === 0.0)
            ? (string) (int) $this->transfer->amount
            : (string) (float) $this->transfer->amount;

        if ($this->statusType === 'created') {
            $flags = [
                'TRY' => '🇹🇷',
                'USD' => '🇺🇸',
                'EUR' => '🇪🇺',
                'EGP' => '🇪🇬',
            ];
            $sourceFlag = $flags[$this->transfer->currency] ?? '';
            $targetFlag = $flags[$this->transfer->target_currency] ?? '🇪🇬';

            $message = "✅ *تم تسجيل الحوالة بنجاح*\n\n"
                . "المبلغ: *{$sourceAmountFormatted} {$this->transfer->currency}* {$sourceFlag}\n"
                . "سعر الصرف: *{$this->transfer->exchange_rate}*\n"
                . "المبلغ المستلم: *{$receivedAmountFormatted} {$this->transfer->target_currency}* {$targetFlag}\n";

            if ($this->transfer->recipient_phone) {
                $message .= "رقم المستفيد:\n```{$this->transfer->recipient_phone}```";
            }

        } elseif ($this->statusType === 'paid') {
            $message = "تم تسليم الحوالة  بنجاح للمستفيد\n"
                . "رقم الحوالة: *{$this->transfer->transfer_number}*\n"
                . "المبلغ المدفوع: *{$receivedAmountFormatted} {$this->transfer->target_currency}*";
        } elseif ($this->statusType === 'cancelled' || $this->statusType === 'rejected') {
            $action = $this->statusType === 'rejected' ? 'رفض' : 'إلغاء';
            $message = "تم {$action} الحوالة رقم *{$this->transfer->transfer_number}*.";
            if ($this->transfer->admin_notes && $this->statusType === 'rejected') {
                $message .= "\nالسبب: " . $this->transfer->admin_notes;
            }
        }

        return [
            'to' => $notifiable->phone,
            'message' => $message,
            'media' => $media,
        ];
    }

    public function toTelegram(mixed $notifiable): array
    {
        if (empty($notifiable->telegram_chat_id)) {
            return [];
        }

        $message = "";
        $document = null;
        $replyMarkup = null;
        $extraMessages = [];
        $branchName = $this->transfer->branch ? $this->transfer->branch->name : 'غير محدد';
        $receivedAmountFormatted = (string) (int) round((float) $this->transfer->received_amount);
        $sourceAmountFormatted = (fmod((float) $this->transfer->amount, 1) === 0.0)
            ? (string) (int) $this->transfer->amount
            : (string) (float) $this->transfer->amount;

        if ($this->statusType === 'created') {
            $message = "✅ *تم إنشاء الحوالة بنجاح!*\n\n"
                . "رقم الحوالة: `{$this->transfer->transfer_number}`\n"
                . "المبلغ: {$sourceAmountFormatted} {$this->transfer->currency}\n"
                . "سعر الصرف: {$this->transfer->exchange_rate}\n"
                . "المبلغ المستلم: {$receivedAmountFormatted} {$this->transfer->target_currency}\n"
                . "المستفيد: {$this->transfer->recipient_name}\n";

            if ($this->transfer->recipient_phone) {
                $message .= "رقم المستفيد: `{$this->transfer->recipient_phone}`\n";
            }

            if ($this->transfer->secret_code) {
                $message .= "🔑 الرمز السري: `{$this->transfer->secret_code}`\n";
            }

            // Build a clean group text for WhatsApp group (no TG markdown, just flags & copyable phone)
            $flags = ['TRY' => '🇹🇷', 'USD' => '🇺🇸', 'EUR' => '🇪🇺', 'EGP' => '🇪🇬'];
            $sourceFlag = $flags[$this->transfer->currency] ?? '';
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


            // Try generating the receipt document immediately
            try {
                $receiptService = app(\App\Services\ReceiptService::class);
                $pdfUrl = $receiptService->generatePdf($this->transfer);
                $document = url($pdfUrl);
            } catch (\Exception $e) {
                // Do nothing if receipt generation fails
            }

        } elseif ($this->statusType === 'paid') {
            $message = "💵 *تم تسليم الحوالة بنجاح!*\n\n"
                . "رقم الحوالة: `{$this->transfer->transfer_number}`\n"
                . "المبلغ المدفوع: {$receivedAmountFormatted} {$this->transfer->target_currency}";
                
            try {
                $receiptService = app(\App\Services\ReceiptService::class);
                $pdfUrl = $receiptService->generatePdf($this->transfer);
                $replyMarkup = [
                    'inline_keyboard' => [
                        [
                            ['text' => '📄 عرض الإيصال', 'url' => url($pdfUrl)]
                        ]
                    ]
                ];
            } catch (\Exception $e) {
                \Log::error("Failed to generate receipt link for paid transfer {$this->transfer->id}: " . $e->getMessage());
            }
            
        } elseif ($this->statusType === 'cancelled' || $this->statusType === 'rejected') {
            $action = $this->statusType === 'rejected' ? 'رفض' : 'إلغاء';
            $message = "❌ *تم {$action} الحوالة*\n\n"
                . "رقم الحوالة: `{$this->transfer->transfer_number}`";
            if ($this->transfer->admin_notes && $this->statusType === 'rejected') {
                $message .= "\nالسبب: {$this->transfer->admin_notes}";
            }
        }

        if (empty($message)) {
            return [];
        }

        $isAdmin = $notifiable->hasRole('Super Admin') || $notifiable->role === 'admin';

        if ($this->statusType === 'created') {
            if ($isAdmin) {
                $replyMarkup = [
                    'inline_keyboard' => [
                        [
                            ['text' => '🟢 قبول وإصدار إيصال', 'callback_data' => "approve_transfer_{$this->transfer->id}"]
                        ],
                        [
                            ['text' => '🔴 رفض الطلب', 'callback_data' => "reject_transfer_{$this->transfer->id}"]
                        ]
                    ]
                ];
            } else if ($document) {
                $replyMarkup = [
                    'inline_keyboard' => [
                        [
                            ['text' => '📄 عرض الإيصال', 'url' => $document]
                        ]
                    ]
                ];
            }
        } elseif ($document) {
            $replyMarkup = [
                'inline_keyboard' => [
                    [
                        ['text' => '📄 عرض الإيصال', 'url' => $document]
                    ]
                ]
            ];
        }

        $payload = [
            'to' => $notifiable->telegram_chat_id,
            'text' => $message,
            'forward_to_whatsapp' => ($this->statusType === 'created'),
            'group_text' => $groupText ?? $message,
            'skip_telegram_send' => true, // Temporarily suspended per user request
        ];

        if ($replyMarkup) {
            $payload['reply_markup'] = $replyMarkup;
        }

        if (!empty($extraMessages)) {
            $payload['extra_messages'] = $extraMessages;
        }

        return $payload;
    }
}
