<?php

namespace App\Http\Controllers;

use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** «اشترك في الإشعارات»: the device that accepted, and the page a notification opens */
class PushSubscriptionController extends Controller
{
    /** The site's public key, asked for only when someone accepts */
    public function key(WebPushService $push): JsonResponse
    {
        return response()->json(['key' => $push->publicKey()]);
    }

    public function store(Request $request, WebPushService $push): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'contentEncoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ]);

        $push->subscribe($request->user(), $data, $request->userAgent());

        return response()->json(['ok' => true]);
    }

    /** A notification tapped on the phone: marked as read, then the page it is about (ours only) */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $record = $request->user()->notifications()->findOrFail($notification);
        $record->markAsRead();

        $url = $record->data['url'] ?? null;

        return redirect()->to((is_string($url) && $url !== '' ? WebPushService::ourUrl($url) : null) ?? url('/'));
    }
}
