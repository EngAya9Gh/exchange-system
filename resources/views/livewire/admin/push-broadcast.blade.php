<div class="max-w-5xl mx-auto space-y-6">
    {{-- Who gets it --}}
    <div class="bg-white rounded-3xl border border-slate-100 shadow-sm p-6">
        <div class="flex flex-col sm:flex-row sm:items-center gap-4">
            <span class="shrink-0 w-12 h-12 rounded-2xl bg-primary-50 text-primary-600 flex items-center justify-center text-2xl" aria-hidden="true">🔔</span>
            <p class="flex-1 text-sm text-slate-600 leading-relaxed">{{ __('messages.push_broadcast_intro') }}</p>
            <div class="flex gap-2">
                <span class="px-3 py-2 rounded-xl bg-emerald-50 text-emerald-700 text-sm font-black whitespace-nowrap">👥 {{ $customers }}</span>
                <span class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-black whitespace-nowrap">📱 {{ $devices }}</span>
            </div>
        </div>
        <p class="mt-3 text-xs font-bold text-slate-500">{{ __('messages.push_stats', ['customers' => $customers, 'devices' => $devices]) }}</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6" x-data="{ title: $wire.entangle('title'), body: $wire.entangle('body') }">
        {{-- The message --}}
        <form wire:submit="send" class="lg:col-span-3 bg-white rounded-3xl border border-slate-100 shadow-sm p-6 space-y-5">
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label for="push-title" class="text-sm font-bold text-slate-700">{{ __('messages.push_title_label') }}</label>
                    <span class="text-xs font-bold text-slate-400" x-text="(title || '').length + ' / 60'"></span>
                </div>
                <input id="push-title" type="text" x-model="title" maxlength="60" placeholder="{{ __('messages.push_title_placeholder') }}"
                    class="w-full rounded-xl border-slate-200 bg-slate-50 px-4 py-3 font-bold text-slate-800 focus:border-primary-500 focus:ring-primary-500">
                @error('title') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <div class="flex items-center justify-between mb-2">
                    <label for="push-body" class="text-sm font-bold text-slate-700">{{ __('messages.push_body_label') }}</label>
                    <span class="text-xs font-bold text-slate-400" x-text="(body || '').length + ' / 180'"></span>
                </div>
                <textarea id="push-body" rows="3" x-model="body" maxlength="180" placeholder="{{ __('messages.push_body_placeholder') }}"
                    class="w-full rounded-xl border-slate-200 bg-slate-50 px-4 py-3 font-semibold text-slate-800 focus:border-primary-500 focus:ring-primary-500"></textarea>
                @error('body') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="push-link" class="block mb-2 text-sm font-bold text-slate-700">{{ __('messages.push_link_label') }}</label>
                <input id="push-link" type="text" wire:model="link" dir="ltr" placeholder="/sims"
                    class="w-full rounded-xl border-slate-200 bg-slate-50 px-4 py-3 font-semibold text-slate-800 focus:border-primary-500 focus:ring-primary-500 text-left">
                <p class="mt-1 text-xs text-slate-500">{{ __('messages.push_link_hint') }}</p>
                @error('link') <p class="mt-1 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
            </div>

            <fieldset>
                <legend class="mb-2 text-sm font-bold text-slate-700">{{ __('messages.push_audience_label') }}</legend>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="flex items-center gap-3 rounded-xl border-2 p-3 cursor-pointer transition {{ $audience === 'customers' ? 'border-primary-500 bg-primary-50' : 'border-slate-100 hover:border-slate-200' }}">
                        <input type="radio" wire:model.live="audience" value="customers" class="text-primary-600 focus:ring-primary-500">
                        <span class="text-sm font-bold text-slate-700">{{ __('messages.push_audience_customers', ['count' => $customers]) }}</span>
                    </label>
                    <label class="flex items-center gap-3 rounded-xl border-2 p-3 cursor-pointer transition {{ $audience === 'me' ? 'border-primary-500 bg-primary-50' : 'border-slate-100 hover:border-slate-200' }}">
                        <input type="radio" wire:model.live="audience" value="me" class="text-primary-600 focus:ring-primary-500">
                        <span class="text-sm font-bold text-slate-700">{{ __('messages.push_audience_me', ['count' => $myDevices]) }}</span>
                    </label>
                </div>
            </fieldset>

            @if ($result)
                <div class="rounded-xl bg-emerald-50 border border-emerald-100 px-4 py-3 text-sm font-bold text-emerald-700" role="status">{{ $result }}</div>
            @endif

            <div class="flex justify-end">
                <button type="submit" wire:loading.attr="disabled" wire:target="send"
                    @if ($audience === 'customers') wire:confirm="{{ __('messages.push_confirm', ['count' => $customers]) }}" @endif
                    class="px-8 py-3 rounded-xl bg-gradient-to-r from-primary-600 to-accent-600 text-white font-black shadow-soft transition hover:-translate-y-0.5 disabled:opacity-60">
                    <span wire:loading.remove wire:target="send">{{ __('messages.push_send') }}</span>
                    <span wire:loading wire:target="send">…</span>
                </button>
            </div>
        </form>

        {{-- How it looks on a phone --}}
        <div class="lg:col-span-2">
            <p class="mb-2 text-sm font-bold text-slate-700">{{ __('messages.push_preview') }}</p>
            <div class="rounded-3xl bg-slate-800 p-4 shadow-inner">
                <div class="rounded-2xl bg-white/95 p-3 flex gap-3 items-start shadow" dir="auto">
                    <img src="{{ asset('logo.png?v=2') }}" alt="" class="w-10 h-10 rounded-xl object-contain bg-white shrink-0">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-black text-slate-900 break-words" x-text="title || @js(__('messages.push_title_label'))"></p>
                        <p class="text-xs text-slate-600 leading-relaxed break-words" x-text="body || @js(__('messages.push_body_label'))"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
