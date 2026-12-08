<?php

namespace App\Livewire\Admin;

use App\Services\WhatsApp\WhatsAppGroups;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * «كروبات واتساب» (2026-12-08): the group of Vodafone Cash transfers and the group of SIM package orders, changed
 * from here instead of .env, with a test message to each. Our main admin only: these groups receive customers'
 * names and numbers.
 */
class WhatsAppGroupsSettings extends Component
{
    /** @var array<string, string> group => ID typed in the field */
    public array $ids = [];

    /** @var array<string, array{ok: bool, text: string}> group => last result shown under its card */
    #[Locked]
    public array $results = [];

    public function mount(): void
    {
        abort_unless($this->allowed(), 403);

        foreach (WhatsAppGroups::all() as $group) {
            $this->ids[$group] = WhatsAppGroups::saved($group);
        }
    }

    protected function allowed(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Admin');
    }

    protected function group(string $group): string
    {
        abort_unless(in_array($group, WhatsAppGroups::all(), true), 404);

        return $group;
    }

    public function save(string $group): void
    {
        abort_unless($this->allowed(), 403);
        $group = $this->group($group);
        unset($this->results[$group]);

        $id = WhatsAppGroups::normalize($this->ids[$group] ?? '');
        $this->ids[$group] = $id;

        if ($id !== '' && !WhatsAppGroups::isValid($id)) {
            $this->addError("ids.{$group}", __('messages.wa_group_invalid'));

            return;
        }

        WhatsAppGroups::save($group, $id, auth()->user());
        $this->results[$group] = ['ok' => true, 'text' => $id === '' ? __('messages.wa_group_cleared') : __('messages.wa_group_saved')];
    }

    public function sendTest(string $group): void
    {
        abort_unless($this->allowed(), 403);
        $group = $this->group($group);
        $this->resetErrorBag("ids.{$group}");

        if (WhatsAppGroups::id($group) === '') {
            $this->results[$group] = ['ok' => false, 'text' => __('messages.wa_group_none')];

            return;
        }
        if (!WhatsAppGroups::hasApiKey()) {
            $this->results[$group] = ['ok' => false, 'text' => __('messages.wa_group_no_key')];

            return;
        }

        // Always Arabic: the group reads Arabic whatever the admin's language
        $message = '✅ *' . __('messages.wa_group_test_title', [], 'ar') . '*'
            . "\n📌 " . __("messages.wa_group_{$group}_title", [], 'ar')
            . "\n👤 " . auth()->user()->name
            . "\n🕒 " . now()->format('Y-m-d H:i');

        $sent = WhatsAppGroups::sendTest($group, $message);
        if ($sent['ok']) {
            $this->results[$group] = ['ok' => true, 'text' => __('messages.wa_group_test_ok')];

            return;
        }

        $text = __('messages.wa_group_test_failed', ['reason' => $sent['error'] ?? '—']);
        // The number's session at Wakeel dropped (phone offline, logged out, number banned …)
        if (str_contains(strtolower((string) $sent['error']), 'not connected')) {
            $text .= ' — ' . __('messages.wa_group_session_hint');
        }
        $this->results[$group] = ['ok' => false, 'text' => $text];
    }

    public function render()
    {
        $groups = [];
        foreach (WhatsAppGroups::all() as $group) {
            $groups[$group] = [
                'current' => WhatsAppGroups::id($group),
                'source' => WhatsAppGroups::source($group),
            ];
        }

        return view('livewire.admin.whats-app-groups-settings', [
            'groups' => $groups,
            'hasApiKey' => WhatsAppGroups::hasApiKey(),
        ]);
    }
}
