<div class="max-w-5xl mx-auto space-y-6">
    {{-- What this page does and where a group's ID comes from --}}
    <div class="bg-white rounded-3xl border border-slate-100 shadow-sm p-6">
        <div class="flex flex-col sm:flex-row sm:items-start gap-4">
            <span class="shrink-0 w-12 h-12 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-2xl" aria-hidden="true">💬</span>
            <div class="flex-1 space-y-2 text-sm text-slate-600 leading-relaxed">
                <p>{{ __('messages.wa_groups_intro') }}</p>
                <p class="text-slate-500">{{ __('messages.wa_groups_how') }}</p>
            </div>
        </div>
        @unless ($hasApiKey)
            <p class="mt-4 rounded-xl bg-rose-50 border border-rose-100 px-4 py-3 text-sm font-bold text-rose-700" role="alert">⚠️ {{ __('messages.wa_group_no_key') }}</p>
        @endunless
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @foreach ($groups as $group => $info)
            <div class="bg-white rounded-3xl border border-slate-100 shadow-sm p-6 flex flex-col" wire:key="wa-group-{{ $group }}">
                <div class="flex items-start gap-3">
                    <span class="shrink-0 w-11 h-11 rounded-2xl bg-primary-50 flex items-center justify-center text-xl" aria-hidden="true">{{ $group === 'sims' ? '📶' : '💸' }}</span>
                    <div class="min-w-0">
                        <h3 class="font-black text-slate-800">{{ __("messages.wa_group_{$group}_title") }}</h3>
                        <p class="mt-0.5 text-xs text-slate-500">{{ __("messages.wa_group_{$group}_desc") }}</p>
                    </div>
                </div>

                {{-- Where messages go now --}}
                <div class="mt-5 rounded-2xl bg-slate-50 px-4 py-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-500">{{ __('messages.wa_group_current') }}</span>
                        @php
                            $badge = [
                                'settings' => 'bg-emerald-100 text-emerald-700',
                                'env' => 'bg-amber-100 text-amber-700',
                                'none' => 'bg-rose-100 text-rose-700',
                            ][$info['source']];
                        @endphp
                        <span class="px-2.5 py-1 rounded-lg text-[11px] font-black {{ $badge }}">{{ __('messages.wa_group_source_' . $info['source']) }}</span>
                    </div>
                    <p class="mt-1.5 font-mono text-sm font-bold text-slate-800 break-all" dir="ltr">{{ $info['current'] ?: '—' }}</p>
                </div>

                <form wire:submit="save('{{ $group }}')" class="mt-5">
                    <label for="wa-group-{{ $group }}" class="block mb-2 text-sm font-bold text-slate-700">{{ __('messages.wa_group_id_label') }}</label>
                    <div class="flex gap-2">
                        <input id="wa-group-{{ $group }}" type="text" wire:model="ids.{{ $group }}" dir="ltr" autocomplete="off" spellcheck="false"
                            placeholder="120363xxxxxxxxxxxx@g.us"
                            class="min-w-0 flex-1 rounded-xl border-slate-200 bg-slate-50 px-4 py-3 font-mono text-sm font-semibold text-slate-800 text-left focus:border-primary-500 focus:ring-primary-500">
                        <button type="submit" wire:loading.attr="disabled" wire:target="save('{{ $group }}')"
                            class="shrink-0 px-5 py-3 rounded-xl bg-gradient-to-r from-primary-600 to-accent-600 text-white text-sm font-black shadow-soft transition hover:-translate-y-0.5 disabled:opacity-60">
                            {{ __('messages.wa_group_save') }}
                        </button>
                    </div>
                    @error("ids.{$group}") <p class="mt-1.5 text-xs font-bold text-rose-600">{{ $message }}</p> @enderror
                    <p class="mt-1.5 text-xs text-slate-400">{{ __('messages.wa_group_empty_hint') }}</p>
                </form>

                <div class="mt-auto pt-5 flex flex-wrap items-center gap-3">
                    <button type="button" wire:click="sendTest('{{ $group }}')" wire:loading.attr="disabled" wire:target="sendTest('{{ $group }}')"
                        class="px-4 py-2.5 rounded-xl border-2 border-emerald-500 bg-emerald-50 text-emerald-700 text-sm font-black transition hover:bg-emerald-100 disabled:opacity-60">
                        <span wire:loading.remove wire:target="sendTest('{{ $group }}')">📨 {{ __('messages.wa_group_test') }}</span>
                        <span wire:loading wire:target="sendTest('{{ $group }}')">…</span>
                    </button>
                </div>

                @if ($result = $results[$group] ?? null)
                    <p class="mt-3 rounded-xl px-4 py-3 text-sm font-bold {{ $result['ok'] ? 'bg-emerald-50 border border-emerald-100 text-emerald-700' : 'bg-rose-50 border border-rose-100 text-rose-700' }}" role="status">{{ $result['text'] }}</p>
                @endif
            </div>
        @endforeach
    </div>
</div>
