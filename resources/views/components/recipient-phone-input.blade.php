{{--
    «هاتف المستفيد» of a Vodafone Cash transfer (2026-12-07): 11 digits. A live count shows while typing; on leaving
    the field the number is written as it will be kept (Arabic digits, spaces, +20 → 01012345678), the same way as
    App\Support\RecipientPhone::normalize(), which the server applies and checks again.
    Used inside a Livewire component with a `recipient_phone` property.
--}}
<div x-data="{
        tidy(v) {
            v = String(v || '').replace(/[٠-٩]/g, (d) => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[۰-۹]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).trim();
            const d = v.replace(/[\s\-\.\(\)\u200E\u200F\u2066-\u2069]+/g, '');
            if (!/^\+?[0-9]+$/.test(d)) return v;
            const code = /^(?:200?(?=1[0-9]{9}$)|900?(?=5[0-9]{9}$))/;
            if (/^(\+|00)/.test(d)) {
                const rest = d.replace(/^(\+|00)/, '');
                return code.test(rest) ? rest.replace(code, '0') : d;
            }
            return d.replace(code, '0');
        },
        count(v) { return this.tidy(v).replace(/[^0-9]/g, '').length; },
        ok(v) { return /^[0-9]{11}$/.test(this.tidy(v)); },
        leave() {
            const v = this.tidy($refs.phone.value);
            if (v !== $refs.phone.value) { $refs.phone.value = v; $refs.phone.dispatchEvent(new Event('input')); }
        },
    }">
    <input x-ref="phone" wire:model="recipient_phone" type="tel" inputmode="numeric" dir="ltr" autocomplete="off"
        placeholder="01XXXXXXXXX" @blur="leave()"
        {{ $attributes->merge(['class' => app()->getLocale() === 'ar' ? 'text-right' : 'text-left']) }}>
    <div class="mt-1.5 flex items-center justify-between gap-2 text-xs font-bold">
        <span class="text-slate-400">{{ __('messages.recipient_phone_hint') }}</span>
        <span dir="ltr" class="tabular-nums"
            :class="ok($wire.recipient_phone) ? 'text-emerald-600' : (count($wire.recipient_phone) >= {{ \App\Support\RecipientPhone::DIGITS }} ? 'text-rose-500' : 'text-slate-400')"
            x-text="count($wire.recipient_phone) + ' / {{ \App\Support\RecipientPhone::DIGITS }}'"></span>
    </div>
</div>
