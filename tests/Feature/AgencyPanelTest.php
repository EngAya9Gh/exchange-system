<?php

namespace Tests\Feature;

use App\Livewire\Admin\AgenciesManager;
use App\Livewire\Agency\MyUsers;
use App\Models\Agency;
use App\Models\BalanceTransaction;
use App\Models\SimPackage;
use App\Models\User;
use App\Services\AgencyBalanceService;
use App\Services\SimOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * «الوكالات» complete (owner, 2026-12-05): the agency owner manages his own users («إدارة مستخدميني»),
 * tops them up from his balance and gives them API keys; the admin keeps the main control.
 */
class AgencyPanelTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $owner;
    protected User $outsider;
    protected Agency $agency;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();

        Notification::fake();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('manage_users', 'web');
        Permission::findOrCreate('receive_telegram_alerts', 'web');
        Role::findOrCreate('Super Admin', 'web')->givePermissionTo('manage_users');
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin', 'username' => 'admin1']);
        $this->admin->assignRole('Super Admin');
        $this->owner = User::factory()->create(['name' => 'Mohammed', 'username' => 'mohammed', 'balance' => 1000]);
        $this->owner->assignRole('Customer');
        $this->outsider = User::factory()->create(['name' => 'Other Shop', 'username' => 'other', 'balance' => 500]);
        $this->outsider->assignRole('Customer');

        $this->agency = Agency::create(['name' => 'محمد للاتصالات', 'slug' => 'mohammed', 'whatsapp' => '905551112233', 'owner_user_id' => $this->owner->id]);
        $this->owner->forceFill(['agency_id' => $this->agency->id])->save();

        config([
            'services.kontor.dealer_code' => null, 'services.kontor.password' => null,
            'services.telekomtl.dealer_code' => null, 'services.telekomtl.password' => null,
            'whatsapp.providers.wakeel.api_key' => 'test-key',
        ]);
        Http::preventStrayRequests();
        Http::fake(['provider.wakeel.cc/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ROUTING_LOCALE');
    }

    protected function member(array $attributes = []): User
    {
        $member = User::factory()->create($attributes + ['name' => 'Shop A', 'username' => 'shopa', 'balance' => 0, 'agency_id' => $this->agency->id]);
        $member->assignRole('Customer');

        return $member;
    }

    public function test_only_an_agency_owner_opens_my_users(): void
    {
        $this->actingAs($this->owner)->get('/ar/my-users')->assertOk()->assertSee(__('messages.agency_my_users'))->assertSee('محمد للاتصالات');
        $this->actingAs($this->outsider)->get('/ar/my-users')->assertForbidden();
        $this->actingAs($this->owner)->get('/ar/apps')->assertOk()->assertSee(__('messages.agency_my_users'));
        $this->actingAs($this->outsider)->get('/ar/apps')->assertOk()->assertDontSee(__('messages.agency_my_users'));
    }

    public function test_owner_opens_edits_and_switches_his_users(): void
    {
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('create')
            ->set('name', 'Shop A')->set('username', 'shop.a')->set('phone', '0555 111 22 33')->set('password', 'secret123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee(__('messages.agency_user_created', ['username' => 'shop.a']));

        $member = User::where('username', 'shop.a')->sole();
        $this->assertSame($this->agency->id, $member->agency_id);   // sees the agency's brand
        $this->assertTrue($member->hasRole('Customer'));            // a plain customer: two levels only
        $this->assertFalse($member->hasRole('Agent'));
        $this->assertEquals(0, $member->balance);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret123', $member->password));

        // The new account logs in with what the owner gave him, and sees the agency's name
        auth()->guard('web')->logout(); // the test was acting as the owner
        $this->post('/login', ['username' => 'shop.a', 'password' => 'secret123'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member);
        $this->get('/ar/sims')->assertOk()->assertSee('محمد للاتصالات');
        auth()->logout();

        // Validation: unique username, Latin letters, password length
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('create')->set('name', 'X')->set('username', 'shop.a')->set('password', 'short')->call('save')
            ->assertHasErrors(['username', 'password'])
            ->set('username', 'محل')->call('save')->assertHasErrors(['username']);

        // Edit (password kept when empty) and switch off / on
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('edit', $member->id)->assertSet('username', 'shop.a')
            ->set('name', 'Shop A Renamed')->call('save')->assertHasNoErrors()
            ->call('toggleActive', $member->id);
        $member->refresh();
        $this->assertSame('Shop A Renamed', $member->name);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('secret123', $member->password));
        $this->assertFalse($member->is_active);
        $this->assertFalse($member->isAvailable());
        $this->assertStringContainsString('محمد للاتصالات', $member->unavailableMessage()); // contact the agency, not us
        $this->assertStringNotContainsString('موقوف', $member->unavailableMessage());
    }

    public function test_owner_cannot_touch_users_that_are_not_his(): void
    {
        foreach ([['edit', $this->outsider->id], ['toggleActive', $this->owner->id] /* not himself */, ['openBalance', $this->outsider->id], ['openApi', $this->outsider->id]] as [$action, $id]) {
            try {
                Livewire::actingAs($this->owner)->test(MyUsers::class)->call($action, $id);
                $this->fail("{$action} on a user that is not his must be refused");
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            }
        }
        $this->assertTrue($this->outsider->fresh()->is_active);
        $this->assertTrue($this->owner->fresh()->is_active);
        Livewire::actingAs($this->owner)->test(MyUsers::class)->assertDontSee('Other Shop');
    }

    public function test_top_up_and_take_back_move_balance_between_owner_and_user(): void
    {
        $member = $this->member();

        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('openBalance', $member->id, 'in')
            ->set('balanceAmount', '300')->set('balanceNote', 'cash paid')
            ->call('saveBalance')
            ->assertHasNoErrors()
            ->assertSee(__('messages.agency_topped_up', ['amount' => '300.00', 'name' => 'Shop A']));
        $this->assertEquals(700, $this->owner->fresh()->balance);
        $this->assertEquals(300, $member->fresh()->balance);

        // More than his balance: refused, nothing moves
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('openBalance', $member->id, 'in')->set('balanceAmount', '800')->call('saveBalance')
            ->assertHasErrors(['balanceAmount']);
        $this->assertEquals(700, $this->owner->fresh()->balance);

        // Take back: never below zero
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('openBalance', $member->id, 'out')->set('balanceAmount', '400')->call('saveBalance')
            ->assertHasErrors(['balanceAmount'])
            ->set('balanceAmount', '100')->call('saveBalance')->assertHasNoErrors();
        $this->assertEquals(800, $this->owner->fresh()->balance);
        $this->assertEquals(200, $member->fresh()->balance);

        // Both statements record it
        $this->assertSame(2, BalanceTransaction::where('user_id', $member->id)->count());
        $this->assertSame(2, BalanceTransaction::where('user_id', $this->owner->id)->count());
        $this->assertStringContainsString('محمد للاتصالات', BalanceTransaction::where('user_id', $member->id)->oldest('id')->first()->notes);
        $this->assertStringContainsString('cash paid', BalanceTransaction::where('user_id', $member->id)->oldest('id')->first()->notes);
        Livewire::actingAs($this->owner)->test(MyUsers::class)->call('openStatement', $member->id)->assertSee('cash paid');

        // The owner's credit limit counts, like for an order
        $this->owner->update(['balance' => 0, 'balance_limit' => 100]);
        app(AgencyBalanceService::class)->transfer($this->owner->fresh(), $member->fresh(), 100, AgencyBalanceService::TOP_UP);
        $this->assertEquals(-100, $this->owner->fresh()->balance);
    }

    public function test_agency_users_order_from_their_own_balance_and_the_group_sees_the_agency(): void
    {
        $member = $this->member(['balance' => 1000]);
        $package = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();

        $order = app(SimOrderService::class)->placeOrder($member, $package->id, '5051234567');
        $this->assertEquals(270, $order->charged_amount);
        $this->assertEquals(730, $member->fresh()->balance);
        $this->assertEquals(1000, $this->owner->fresh()->balance); // the owner is charged only when he tops up
        $message = (string) Http::recorded(fn (Request $r) => str_contains($r->url(), 'provider.wakeel.cc'))->last()[0]['message'];
        $this->assertStringContainsString('🏷️ الوكالة: محمد للاتصالات', $message);
    }

    public function test_owner_gives_his_users_api_keys(): void
    {
        $member = $this->member(['balance' => 1000]);
        $component = Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('openApi', $member->id)
            ->assertSee(__('messages.agency_api_none'))
            ->call('issueApiKey');
        $key = $component->get('newApiToken');
        $this->assertStringStartsWith('vc_', $key);

        $this->json('GET', '/api/v1/balance', [], ['Authorization' => 'Bearer ' . $key])->assertOk()->assertJsonPath('balance.balance', 1000);

        // Disabling the agency closes the API too
        $this->agency->update(['is_active' => false]);
        $this->json('GET', '/api/v1/balance', [], ['Authorization' => 'Bearer ' . $key])->assertStatus(403)->assertJsonPath('error.code', 'account_unavailable');
        $this->agency->update(['is_active' => true]);

        Livewire::actingAs($this->owner)->test(MyUsers::class)->call('openApi', $member->id)->call('revokeApiKey');
        $this->json('GET', '/api/v1/balance', [], ['Authorization' => 'Bearer ' . $key])->assertStatus(401);
    }

    public function test_disabling_the_agency_blocks_the_owner_and_his_users(): void
    {
        $member = $this->member(['password' => bcrypt('secret123')]);
        $this->agency->update(['is_active' => false]);

        // Login refused with the agency's contact, never «موقوف»
        $this->post('/login', ['username' => 'shopa', 'password' => 'secret123'])
            ->assertSessionHasErrors(['username' => $this->agency->unavailableMessage()]);
        $this->assertGuest();
        $this->assertStringNotContainsString('موقوف', $this->agency->unavailableMessage());
        $this->assertStringContainsString('+905551112233', $this->agency->unavailableMessage());

        // Someone already logged in is signed out at the next page
        $this->actingAs($this->owner)->get('/ar/apps')->assertRedirect(route('login'));
        $this->assertGuest();

        // And cannot be charged for an order
        $package = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();
        $this->expectException(\App\Exceptions\SimOrderException::class);
        app(SimOrderService::class)->placeOrder($member->fresh(), $package->id, '5051234567');
    }

    public function test_admin_sets_the_owner_and_keeps_two_levels(): void
    {
        $agency = Agency::create(['name' => 'Ali Telekom', 'slug' => 'ali', 'whatsapp' => '905554443322']);
        $ali = User::factory()->create(['name' => 'Ali', 'username' => 'ali']);
        $ali->assignRole('Customer');
        $member = $this->member();

        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->assertSee(__('messages.agency_no_owner'))
            ->call('edit', $agency->id)
            ->set('ownerUsername', 'nobody')->call('save')->assertHasErrors(['ownerUsername'])
            ->set('ownerUsername', 'admin1')->call('save')->assertHasErrors(['ownerUsername'])      // staff
            ->set('ownerUsername', 'mohammed')->call('save')->assertHasErrors(['ownerUsername'])    // owns another agency
            ->set('ownerUsername', 'shopa')->call('save')->assertHasErrors(['ownerUsername'])       // a user of another agency
            ->set('ownerUsername', 'ali')->call('save')->assertHasNoErrors();

        $this->assertSame($ali->id, $agency->fresh()->owner_user_id);
        $this->assertSame($agency->id, $ali->fresh()->agency_id);        // he sees his own brand
        $this->assertSame($agency->id, $ali->fresh()->ownedAgency->id);
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)->assertSee(__('messages.agency_owner_is', ['name' => 'Ali', 'username' => 'ali']));
    }

    public function test_installed_app_takes_the_agency_name_and_logo(): void
    {
        $this->get('/manifest.webmanifest?a=mohammed')->assertOk()
            ->assertJsonPath('name', 'محمد للاتصالات')
            ->assertJsonPath('start_url', '/a/mohammed');
        $this->agency->update(['logo_path' => 'storage/agencies/m.png']);
        \App\Support\Brand::forgetCache(); // a new request in real life
        $this->get('/manifest.webmanifest?a=mohammed')->assertJsonPath('icons.0.src', '/storage/agencies/m.png');

        \App\Support\Brand::forgetCache();
        $ours = $this->get('/manifest.webmanifest')->assertOk()->json();
        $this->assertStringContainsString('Teacher VC', $ours['name']);

        // The pages point at it, with the agency
        $this->actingAs($this->owner)->get('/ar/apps')->assertSee('manifest.webmanifest?a=mohammed', false);
    }
}
