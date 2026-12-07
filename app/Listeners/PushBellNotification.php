<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\WebPushService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * What reaches a user's bell (🔔) also arrives on the phones/computers where he accepted notifications.
 * Sent after the page has answered, so nobody waits for it; in a background task, right away.
 */
class PushBellNotification
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || !$event->notifiable instanceof User || !$event->response instanceof DatabaseNotification) {
            return;
        }

        $user = $event->notifiable;
        if (!$user->pushSubscriptions()->exists()) {
            return;
        }

        $data = (array) $event->response->data;
        $title = trim((string) ($data['title'] ?? '')) ?: __('messages.push_default_title');
        $body = trim((string) ($data['message'] ?? ''));
        $id = (string) $event->response->id;

        $send = fn () => app(WebPushService::class)->sendToUser($user, $title, $body, route('push.open', ['notification' => $id]), 'n-' . $id);

        app()->runningInConsole() ? $send() : app()->terminating($send);
    }
}
