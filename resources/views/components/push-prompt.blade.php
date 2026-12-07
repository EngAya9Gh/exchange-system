{{--
    «خليك أول من يعرف» (2026-12-07): asks a signed-in account to accept notifications on this phone/computer
    (WebPushService). Shown when the browser can receive them and nothing was decided on it yet; «لاحقاً» asks again
    after 3 days. A device that already accepted stays with the account signed in now.
    iPhone: only once the site is added to the home screen (Apple's rule); in Safari itself nothing is shown.
--}}
@php
    $promptUser = auth()->user();
@endphp
@if ($promptUser && !request()->routeIs('otp.*'))
    <div x-data="pushPrompt({ keyUrl: @js(route('push.key')), saveUrl: @js(route('push.subscribe')), userKey: @js((string) $promptUser->id) })"
        x-show="open" style="display: none" x-transition.opacity.duration.300ms
        class="fixed inset-x-0 bottom-0 z-[60] flex justify-center px-3 pb-3 sm:pb-6 pointer-events-none" role="dialog"
        aria-labelledby="push-prompt-title" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
        <div class="pointer-events-auto w-full max-w-xl rounded-2xl bg-gradient-to-r from-primary-600 to-accent-600 p-4 text-white shadow-2xl ring-1 ring-black/5">
            <div class="flex items-start gap-3">
                <span class="shrink-0 w-11 h-11 rounded-xl bg-white/15 flex items-center justify-center text-2xl" aria-hidden="true">🔔</span>
                <div class="min-w-0 flex-1">
                    <p id="push-prompt-title" class="font-black text-base leading-snug">{{ __('messages.push_prompt_title') }}</p>
                    <p class="mt-1 text-sm text-white/90 leading-relaxed">
                        {{ \App\Support\Brand::of($promptUser) ? __('messages.push_prompt_body_agency') : __('messages.push_prompt_body') }}
                    </p>
                </div>
            </div>
            <div class="mt-3 flex justify-end gap-2">
                <button type="button" @click="later()"
                    class="px-4 py-2 rounded-xl bg-white/15 hover:bg-white/25 font-bold text-sm transition">{{ __('messages.push_prompt_later') }}</button>
                <button type="button" @click="enable()" :disabled="busy"
                    class="px-5 py-2 rounded-xl bg-white text-primary-700 hover:bg-primary-50 font-black text-sm shadow transition disabled:opacity-60">
                    <span x-show="!busy">{{ __('messages.push_prompt_enable') }}</span>
                    <span x-show="busy" style="display: none">…</span>
                </button>
            </div>
        </div>
    </div>

    <script>
        window.pushPrompt = window.pushPrompt || function (config) {
            const LATER_KEY = 'pushPromptLaterAt';
            const SYNCED_KEY = 'pushPromptSyncedFor';
            const ASK_AGAIN_AFTER = 3 * 24 * 3600 * 1000;

            const toKey = (base64) => {
                const padded = (base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/');
                return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
            };
            const save = (subscription) => fetch(config.saveUrl, {
                method: 'POST',
                credentials: 'same-origin',
                redirect: 'error', // signed out meanwhile: not saved
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                body: JSON.stringify(Object.assign(subscription.toJSON(), {
                    contentEncoding: ((window.PushManager && PushManager.supportedContentEncodings) || ['aesgcm'])[0],
                })),
            }).then((response) => {
                if (!response.ok) throw new Error('push save ' + response.status);
                sessionStorage.setItem(SYNCED_KEY, config.userKey);
            });

            return {
                open: false,
                busy: false,
                async init() {
                    if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;
                    if (Notification.permission === 'denied') return;

                    let registration;
                    try {
                        registration = await navigator.serviceWorker.register('/sw.js');
                    } catch (e) {
                        return;
                    }

                    const existing = await registration.pushManager.getSubscription();
                    if (existing && Notification.permission === 'granted') {
                        // Accepted before on this device: it goes with the account signed in now
                        if (sessionStorage.getItem(SYNCED_KEY) !== config.userKey) save(existing).catch(() => {});
                        return;
                    }

                    if (Date.now() - parseInt(localStorage.getItem(LATER_KEY) || '0', 10) < ASK_AGAIN_AFTER) return;
                    setTimeout(() => { this.open = true; }, 1500);
                },
                later() {
                    this.open = false;
                    localStorage.setItem(LATER_KEY, String(Date.now()));
                },
                async enable() {
                    this.busy = true;
                    try {
                        if (await Notification.requestPermission() !== 'granted') {
                            this.later();
                            return;
                        }
                        const registration = await navigator.serviceWorker.ready;
                        let subscription = await registration.pushManager.getSubscription();
                        if (!subscription) {
                            const { key } = await (await fetch(config.keyUrl, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })).json();
                            subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: toKey(key) });
                        }
                        await save(subscription);
                        this.open = false;
                    } catch (e) {
                        console.warn('Notifications:', e);
                        this.later();
                    } finally {
                        this.busy = false;
                    }
                },
            };
        };
    </script>
@endif
