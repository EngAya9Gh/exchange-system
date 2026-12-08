<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\WhatsAppGroupsSettings;
use App\Models\Setting;
use App\Models\User;
use App\Services\TelegramService;
use App\Services\WhatsApp\SimOrderGroupNotifier;
use App\Services\WhatsApp\WhatsAppGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * «كروبات واتساب» (2026-12-08): after the number was banned and replaced with new groups, the transfers group and
 * the package orders group are changed from the admin panel instead of .env; .env stays the fallback.
 */
class WhatsAppGroupsSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    /** What Wakeel answers the next send with */
    protected array $wakeelReply = [200, ['status' => true]];

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();

        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('Super Admin', 'web');
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->admin->assignRole('Super Admin');

        config([
            'whatsapp.providers.wakeel.api_key' => 'test-key',
            'whatsapp.providers.wakeel.group_id' => '111111111111111111@g.us',
            'whatsapp.providers.wakeel.sim_group_id' => '222222222222222222@g.us',
        ]);

        Http::preventStrayRequests();
        Http::fake(['provider.wakeel.cc/*' => fn () => Http::response($this->wakeelReply[1], $this->wakeelReply[0])]);
    }

    /** @return list<string> the group IDs Wakeel was asked to post to */
    protected function postedTo(): array
    {
        return Http::recorded(fn (Request $r) => str_contains($r->url(), 'provider.wakeel.cc'))
            ->map(fn ($pair) => $pair[0]['phone'])->values()->all();
    }

    public function test_only_our_main_admin_opens_it(): void
    {
        $staff = User::factory()->create();
        $staff->assignRole('Agent');
        $customer = User::factory()->create();
        $customer->assignRole('Customer');

        Livewire::actingAs($staff)->test(WhatsAppGroupsSettings::class)->assertForbidden();
        Livewire::actingAs($customer)->test(WhatsAppGroupsSettings::class)->assertForbidden();

        Livewire::actingAs($this->admin)->test(AdminDashboard::class)->assertSee(__('messages.wa_groups_menu'))
            ->set('activeTab', 'whatsapp_groups')->assertSeeLivewire(WhatsAppGroupsSettings::class);
        Livewire::actingAs($staff)->test(AdminDashboard::class)->assertDontSee(__('messages.wa_groups_menu'));
    }

    public function test_until_something_is_saved_the_env_groups_are_used(): void
    {
        Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
            ->assertSee('111111111111111111@g.us')->assertSee('222222222222222222@g.us')
            ->assertSee(__('messages.wa_group_source_env'));

        app(TelegramService::class)->sendToWhatsAppGroup('حوالة');
        app(SimOrderGroupNotifier::class)->sendAutoSendNotice('x', true, 'Admin');

        $this->assertSame(['111111111111111111@g.us', '222222222222222222@g.us'], $this->postedTo());
    }

    public function test_the_new_groups_saved_here_get_the_messages(): void
    {
        Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
            ->set('ids.transfers', ' 120363000000000001@g.us ')->call('save', 'transfers')->assertHasNoErrors()
            ->assertSee(__('messages.wa_group_saved'))
            // pasted without "@g.us"
            ->set('ids.sims', '120363000000000002')->call('save', 'sims')->assertHasNoErrors()
            ->assertSet('ids.sims', '120363000000000002@g.us')
            ->assertSee(__('messages.wa_group_source_settings'));

        $this->assertSame('120363000000000001@g.us', WhatsAppGroups::id(WhatsAppGroups::TRANSFERS));

        app(TelegramService::class)->sendToWhatsAppGroup('حوالة');
        app(SimOrderGroupNotifier::class)->sendAutoSendNotice('x', true, 'Admin');

        $this->assertSame(['120363000000000001@g.us', '120363000000000002@g.us'], $this->postedTo());
    }

    public function test_a_wrong_id_is_refused_and_an_empty_one_goes_back_to_env(): void
    {
        $this->assertTrue(WhatsAppGroups::isValid('905321234567-1612345678@g.us')); // the older group form

        foreach (['https://chat.whatsapp.com/AbCdEf', '+90 532 123 45 67', 'abc@g.us', '120363@s.whatsapp.net', '120363', '905321234567@g.us'] as $wrong) {
            Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
                ->set('ids.sims', $wrong)->call('save', 'sims')->assertHasErrors('ids.sims');
        }
        $this->assertSame(0, Setting::where('key', 'whatsapp_group_sims')->count());

        Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
            ->set('ids.sims', '120363000000000002@g.us')->call('save', 'sims')
            ->set('ids.sims', '')->call('save', 'sims')->assertHasNoErrors()
            ->assertSee(__('messages.wa_group_cleared'));

        $this->assertSame('222222222222222222@g.us', WhatsAppGroups::id(WhatsAppGroups::SIMS));
        $this->assertSame('env', WhatsAppGroups::source(WhatsAppGroups::SIMS));
    }

    public function test_a_test_message_says_whether_it_arrived(): void
    {
        Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
            ->call('sendTest', 'sims')->assertSee(__('messages.wa_group_test_ok'));

        $sent = Http::recorded()->last()[0];
        $this->assertSame('222222222222222222@g.us', $sent['phone']);
        $this->assertStringContainsString(__('messages.wa_group_test_title', [], 'ar'), $sent['message']);
        $this->assertStringContainsString(__('messages.wa_group_sims_title', [], 'ar'), $sent['message']);
        $this->assertSame('Bearer test-key', $sent->header('Authorization')[0]);

        // The number's session at Wakeel dropped: Wakeel's reason and how it comes back
        $this->wakeelReply = [400, ['error' => ['message' => 'WhatsApp session is not connected']]];
        Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
            ->call('sendTest', 'transfers')
            ->assertSee('WhatsApp session is not connected')
            ->assertSee(__('messages.wa_group_session_hint'));
    }

    public function test_without_a_wakeel_key_nothing_is_sent_and_it_says_so(): void
    {
        config(['whatsapp.providers.wakeel.api_key' => '']);

        Livewire::actingAs($this->admin)->test(WhatsAppGroupsSettings::class)
            ->assertSee(__('messages.wa_group_no_key'))
            ->call('sendTest', 'sims');

        Http::assertNothingSent();
    }
}
