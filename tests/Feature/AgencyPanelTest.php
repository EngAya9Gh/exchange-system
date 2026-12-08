<?php

namespace Tests\Feature;

use App\Livewire\Admin\AgenciesManager;
use App\Livewire\Admin\AgentWholesalePrices;
use App\Livewire\Admin\DepositRequests;
use App\Livewire\Admin\UserManagement;
use App\Livewire\Agency\MyUsers;
use App\Livewire\Agency\PriceList;
use App\Models\AgencyPackagePrice;
use App\Models\AgencyPriceLevel;
use App\Models\SimOrder;
use App\Support\AgencyPricing;
use App\Livewire\Customer\DepositFunds;
use App\Models\DepositRequest;
use App\Notifications\AgencyDepositRequestNotification;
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
        $this->actingAs($this->owner)->get('/ar/my-users')->assertOk()->assertSee(__('messages.agency_panel'))->assertSee('محمد للاتصالات');
        $this->actingAs($this->outsider)->get('/ar/my-users')->assertForbidden();
        $this->actingAs($this->owner)->get('/ar/apps')->assertOk()->assertSee(__('messages.agency_panel'));
        $this->actingAs($this->outsider)->get('/ar/apps')->assertOk()->assertDontSee(__('messages.agency_panel'));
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

    /** Stopping the agency (2026-12-08): its users and its panel stop; the owner keeps using his own account */
    public function test_disabling_the_agency_stops_its_users_and_panel_but_not_the_owner(): void
    {
        $member = $this->member(['password' => bcrypt('secret123')]);
        $this->owner->forceFill(['password' => bcrypt('owner123')])->save();
        $this->agency->update(['is_active' => false]);

        // His users: login refused with the agency's contact, never «موقوف»
        $this->post('/login', ['username' => 'shopa', 'password' => 'secret123'])
            ->assertSessionHasErrors(['username' => $this->agency->unavailableMessage()]);
        $this->assertGuest();
        $this->assertStringNotContainsString('موقوف', $this->agency->unavailableMessage());
        $this->assertStringContainsString('+905551112233', $this->agency->unavailableMessage());

        // One already logged in is signed out at the next page, on his agency's page
        $this->actingAs($member->fresh())->get('/ar/sims')->assertRedirect(route('login', ['a' => 'mohammed']));
        $this->assertGuest();

        // And cannot be charged for an order
        $package = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();
        try {
            app(SimOrderService::class)->placeOrder($member->fresh(), $package->id, '5051234567');
            $this->fail('A stopped agency\'s user placed an order');
        } catch (\App\Exceptions\SimOrderException) {
        }

        // The owner signs in and orders for himself as before
        $this->post('/login', ['username' => 'mohammed', 'password' => 'owner123'])->assertRedirect(route('apps', absolute: false));
        $this->assertTrue($this->owner->fresh()->isAvailable());
        $this->get('/ar/apps')->assertOk()->assertSee(__('messages.agency_stopped_badge'));
        $order = app(SimOrderService::class)->placeOrder($this->owner->fresh(), $package->id, '5051234567');
        $this->assertSame($this->owner->id, $order->user_id);

        // His panel says the agency is stopped, and nothing in it can be changed
        Livewire::actingAs($this->owner->fresh())->test(MyUsers::class)
            ->assertSee(__('messages.agency_panel_stopped_title'))
            ->assertDontSee(__('messages.agency_add_user'));
        Livewire::actingAs($this->owner->fresh())->test(MyUsers::class)->call('openApi', $member->id)->assertForbidden();

        // Enabled again: everything is back
        $this->agency->update(['is_active' => true]);
        $this->assertTrue($member->fresh()->isAvailable());
        Livewire::actingAs($this->owner->fresh())->test(MyUsers::class)
            ->assertDontSee(__('messages.agency_panel_stopped_title'))->assertSee(__('messages.agency_add_user'));
    }

    /** An owner whose own account is deactivated is told to contact us, not his own agency's number */
    public function test_a_deactivated_owner_is_sent_to_us(): void
    {
        $this->owner->forceFill(['is_active' => false])->save();

        $this->assertFalse($this->owner->fresh()->isAvailable());
        $this->assertSame(__('messages.account_unavailable'), $this->owner->fresh()->unavailableMessage());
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
        // No logo yet: a neutral icon on the phone (home screen, opening screen, tab) — never ours
        $noLogo = $this->get('/manifest.webmanifest?a=mohammed')->assertOk()
            ->assertJsonPath('name', 'محمد للاتصالات')
            ->assertJsonPath('start_url', '/a/mohammed')
            ->json('icons');
        $this->assertSame(['192x192', '512x512'], array_column($noLogo, 'sizes'));
        foreach ($noLogo as $icon) {
            $this->assertStringEndsWith('/agency-icon.png', $icon['src']);
        }
        \App\Support\Brand::forgetCache();
        $this->get('/login?a=mohammed')->assertSee('agency-icon.png', false)->assertDontSee('logo.png', false);

        $this->agency->update(['logo_path' => 'storage/agencies/m.png']);
        \App\Support\Brand::forgetCache(); // a new request in real life
        $icons = $this->get('/manifest.webmanifest?a=mohammed')->json('icons');
        $this->assertCount(2, $icons);
        $this->assertStringContainsString('/agency-logo/' . $this->agency->id, $icons[0]['src']);
        $this->assertStringContainsString('/agency-logo/' . $this->agency->id, $icons[1]['src']);

        \App\Support\Brand::forgetCache();
        $ours = $this->get('/manifest.webmanifest')->assertOk()->json();
        $this->assertStringContainsString('Teacher VC', $ours['name']);

        // The pages point at it, with the agency
        $this->actingAs($this->owner)->get('/ar/apps')->assertSee('manifest.webmanifest?a=mohammed', false);
    }

    /* ── Owner's review (2026-12-06): the agency for the packages system, run by the agent himself ── */

    public function test_agency_users_have_the_packages_system_only(): void
    {
        $member = $this->member();

        $this->actingAs($member)->get('/ar/dashboard')->assertRedirect(route('sims.dashboard'));
        $this->actingAs($member)->get('/ar/apps')->assertRedirect(route('sims.dashboard'));
        $this->actingAs($member)->get('/ar/invoices')->assertRedirect(route('sims.dashboard'));
        $this->actingAs($member)->get('/ar/sims')->assertOk()->assertDontSee(__('messages.change_system'));

        // The owner stays our customer: every system, plus his panel
        $this->actingAs($this->owner)->get('/ar/dashboard')->assertOk();
        $this->actingAs($this->owner)->get('/ar/apps')->assertOk()->assertSee(__('messages.agency_panel'));
    }

    public function test_an_agency_users_deposit_request_goes_to_the_agency(): void
    {
        $this->agency->update(['payment_methods' => [['name' => 'شام كاش الوكالة', 'details' => 'Mohammed 123']]]);
        $member = $this->member(['balance' => 0]);

        // He sees the agency's accounts, not ours
        $deposit = Livewire::actingAs($member)->test(DepositFunds::class)
            ->assertSee('شام كاش الوكالة')->assertSee('Mohammed 123')
            ->assertDontSee('ABDULKADER ALABD')
            ->assertSet('method', 'a0')
            ->set('amount', 300)
            ->call('submit')
            ->assertHasNoErrors();
        $this->assertStringContainsString('wa.me/905551112233', json_encode($deposit->effects['xjs'] ?? [], JSON_UNESCAPED_SLASHES));

        $request = DepositRequest::sole();
        $this->assertSame($this->agency->id, $request->agency_id);
        $this->assertSame('شام كاش الوكالة', $request->method);
        Notification::assertSentTo($this->owner, AgencyDepositRequestNotification::class);

        // Not in our queue, and we cannot approve it
        Livewire::actingAs($this->admin)->test(DepositRequests::class)->assertDontSee('Shop A');
        try {
            Livewire::actingAs($this->admin)->test(DepositRequests::class)->call('approve', $request->id);
            $this->fail('An agency request must not be approved by us');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
        }
        $this->assertSame('pending', $request->fresh()->status);

        // The agent approves it: from his balance to the user's, once
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('setTab', 'deposits')
            ->assertSee('Shop A')->assertSee('300.00')
            ->call('approveDeposit', $request->id)
            ->assertSee(__('messages.agency_deposit_approved', ['amount' => '300.00', 'name' => 'Shop A']))
            ->call('approveDeposit', $request->id)
            ->assertSee(__('messages.agency_deposit_already_done'));

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertEquals(300, (float) $member->fresh()->balance);
        $this->assertEquals(700, (float) $this->owner->fresh()->balance);
        $this->assertSame(2, BalanceTransaction::where('notes', 'like', '%#' . $request->id . '%')->count());
    }

    public function test_the_agent_cannot_approve_beyond_his_balance(): void
    {
        $member = $this->member();
        $request = DepositRequest::create(['user_id' => $member->id, 'agency_id' => $this->agency->id, 'amount' => 5000, 'method' => 'x', 'receipt_image' => null, 'status' => 'pending']);

        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('setTab', 'deposits')
            ->call('approveDeposit', $request->id)
            ->assertSee(__('messages.agency_owner_balance_low'));
        $this->assertSame('pending', $request->fresh()->status);
        $this->assertEquals(0, (float) $member->fresh()->balance);

        Livewire::actingAs($this->owner)->test(MyUsers::class)->call('rejectDeposit', $request->id);
        $this->assertSame('rejected', $request->fresh()->status);
    }

    public function test_the_owner_and_our_customers_still_pay_us(): void
    {
        foreach ([$this->owner, $this->outsider] as $customer) {
            $deposit = Livewire::actingAs($customer)->test(DepositFunds::class)
                ->assertSee('ABDULKADER ALABD')
                ->set('amount', 100)->call('submit')->assertHasNoErrors();
            $this->assertStringContainsString('wa.me/' . \App\Support\Brand::DEFAULT_WHATSAPP, json_encode($deposit->effects['xjs'] ?? [], JSON_UNESCAPED_SLASHES));
        }
        $this->assertSame(2, DepositRequest::whereNull('agency_id')->where('method', 'sham')->count());
        Notification::assertNotSentTo($this->owner, AgencyDepositRequestNotification::class);
    }

    public function test_the_agent_sees_his_users_orders_only(): void
    {
        $member = $this->member(['balance' => 1000]);
        $package = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();
        $mine = app(SimOrderService::class)->placeOrder($member, $package->id, '5051112233');
        $other = app(SimOrderService::class)->placeOrder($this->outsider, $package->id, '5059998877');

        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('showOrders', $member->id)
            ->assertSet('tab', 'orders')
            ->assertSee($mine->order_number)
            ->assertDontSee($other->order_number)
            ->set('ordersUserId', '')
            ->assertSee('5051112233')
            ->assertDontSee('5059998877');
    }

    public function test_the_agent_sets_his_own_name_logo_color_and_accounts(): void
    {
        $member = $this->member();

        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('setTab', 'settings')
            ->assertSet('agencyName', 'محمد للاتصالات')
            ->set('agencyName', 'محمد موبايل')
            ->set('agencyWhatsapp', '0555 777 66 55')
            ->set('agencyColor', '#2563EB')
            ->call('addPaymentMethod')
            ->set('paymentMethods.0.name', 'Ziraat')
            ->set('paymentMethods.0.details', 'TR00 1234')
            ->call('addPaymentMethod')                 // an empty row is dropped
            ->call('saveSettings')
            ->assertHasNoErrors()
            ->assertSee(__('messages.agency_settings_saved'));

        $agency = $this->agency->fresh();
        $this->assertSame('محمد موبايل', $agency->name);
        $this->assertSame('905557776655', $agency->whatsapp);
        $this->assertSame('#2563eb', $agency->color);
        $this->assertSame([['name' => 'Ziraat', 'details' => 'TR00 1234', 'logo' => null]], $agency->paymentMethods());
        $this->assertSame('37 99 235', $agency->palette()[600]);

        // His users see his name and color everywhere
        $this->actingAs($member)->get('/ar/sims')->assertOk()->assertSee('محمد موبايل')->assertSee('--brand-600:37 99 235', false);

        // A wrong number is refused; the slug stays the admin's
        Livewire::actingAs($this->owner)->test(MyUsers::class)->call('setTab', 'settings')->set('agencyWhatsapp', '12')->call('saveSettings')->assertHasErrors(['agencyWhatsapp']);
        $this->assertSame('mohammed', $agency->fresh()->slug);
    }

    public function test_admin_opens_a_new_account_for_the_agency_owner(): void
    {
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->call('create')
            ->assertSet('ownerMode', 'new')
            ->set('name', 'Ali Telekom')
            ->set('whatsapp', '905554443322')
            ->call('save')
            ->assertHasErrors(['newOwnerName', 'newOwnerUsername', 'newOwnerPassword'])
            ->set('newOwnerName', 'Ali')
            ->set('newOwnerUsername', 'mohammed')       // taken
            ->set('newOwnerPassword', 'secret123')
            ->call('save')
            ->assertHasErrors(['newOwnerUsername'])
            ->set('newOwnerUsername', 'ali.tel')
            ->call('save')
            ->assertHasNoErrors();

        $agency = Agency::where('slug', 'ali-telekom')->sole();
        $ali = User::where('username', 'ali.tel')->sole();
        $this->assertSame($ali->id, $agency->owner_user_id);
        $this->assertSame($agency->id, $ali->agency_id);
        $this->assertTrue($ali->hasRole('Customer'));
        $this->assertFalse($ali->hasAnyRole(['Agent', 'Super Admin']));
        $this->assertTrue((bool) $ali->is_wholesale);
        $this->assertFalse($ali->isAgencyMember());

        auth()->guard('web')->logout();
        $this->post('/login', ['username' => 'ali.tel', 'password' => 'secret123'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($ali);
    }

    public function test_the_logo_is_served_without_the_storage_link(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $file = \Illuminate\Http\UploadedFile::fake()->image('logo.png', 120, 60);

        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('setTab', 'settings')
            ->set('agencyLogo', $file)
            ->call('saveSettings')
            ->assertHasNoErrors();

        $agency = $this->agency->fresh();
        $this->assertStringStartsWith('storage/agencies/', $agency->logo_path);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists(\Illuminate\Support\Str::after($agency->logo_path, 'storage/'));

        $url = $agency->logoUrl();
        $this->assertStringContainsString('/agency-logo/' . $agency->id . '?v=', $url);
        $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertHeader('Content-Type', 'image/png');

        // Its users see it on every page (tab icon too)
        $this->actingAs($this->member())->get('/ar/sims')->assertSee('/agency-logo/' . $agency->id, false);

        // A missing file or another path is a plain 404
        $agency->update(['logo_path' => 'storage/agencies/none.png']);
        $this->get('/agency-logo/' . $agency->id)->assertNotFound();
        $agency->update(['logo_path' => 'storage/../.env']);
        $this->get('/agency-logo/' . $agency->id)->assertNotFound();
    }

    public function test_ready_made_payment_methods_show_with_their_logo(): void
    {
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('setTab', 'settings')
            ->call('addPaymentMethod', 'sham')
            ->assertSet('paymentMethods.0.name', 'شام كاش')
            ->assertSet('paymentMethods.0.logo', 'sham.jpg')
            ->call('saveSettings')
            ->assertHasErrors(['paymentMethods.0.details'])           // his own account details are needed
            ->set('paymentMethods.0.details', 'Mohammed · 0991234567')
            ->set('paymentMethods.0.logo', '../../.env')              // only the ready-made logos are kept
            ->call('saveSettings')
            ->assertHasNoErrors();
        $this->assertSame([['name' => 'شام كاش', 'details' => 'Mohammed · 0991234567', 'logo' => null]], $this->agency->fresh()->paymentMethods());

        Livewire::actingAs($this->owner)->test(MyUsers::class)->call('setTab', 'settings')
            ->call('removePaymentMethod', 0)->call('addPaymentMethod', 'sham')
            ->set('paymentMethods.0.details', 'Mohammed · 0991234567')->call('saveSettings')->assertHasNoErrors();

        Livewire::actingAs($this->member())->test(DepositFunds::class)
            ->assertSee('شام كاش')->assertSee('Mohammed · 0991234567')->assertSee('sham.jpg')
            ->assertDontSee(__('messages.agency_deposit_contact_method'));
    }

    public function test_admin_picks_an_existing_owner_from_a_searchable_list(): void
    {
        $ali = User::factory()->create(['name' => 'Ali Mobile', 'username' => 'alimob', 'phone' => '905551234567']);
        $ali->assignRole('Customer');
        $staff = User::factory()->create(['name' => 'Ali Staff', 'username' => 'alistaff']);
        $staff->assignRole('Agent');
        $this->member(['name' => 'Ali Shop', 'username' => 'alishop']);     // already a user of «محمد للاتصالات»

        $component = Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->call('create')
            ->set('ownerMode', 'existing')
            ->assertSee(__('messages.agency_owner_search_hint'))
            ->set('ownerSearch', 'Ali')
            ->assertSee('Ali Mobile')
            ->assertDontSee('Ali Staff')                                      // staff never listed
            ->assertSee('Ali Shop')->assertSee(__('messages.agency_owner_in_other_agency'))
            ->set('ownerSearch', '1234567')                                    // by phone too
            ->assertSee('Ali Mobile')
            ->set('ownerSearch', 'zzz')
            ->assertSee(__('messages.agency_owner_no_match'))
            ->call('selectOwner', $staff->id)
            ->assertHasErrors(['ownerUsername'])
            ->call('selectOwner', $ali->id)
            ->assertHasNoErrors()
            ->assertSet('ownerUsername', 'alimob')
            ->assertSet('ownerSearch', '')
            ->assertSee('Ali Mobile')->assertSee(__('messages.agency_owner_change'));

        $component->set('name', 'Ali Telekom')->set('whatsapp', '905554443322')->call('save')->assertHasNoErrors();
        $this->assertSame($ali->id, Agency::where('slug', 'ali-telekom')->sole()->owner_user_id);
    }

    /* ───────────── The agent's own prices (owner, 2026-12-05) ───────────── */

    /** The 5 GB package, 270 for everyone and 140 for a wholesale account; the agent is a wholesale account */
    protected function pricedPackages(): array
    {
        $this->owner->forceFill(['is_wholesale' => true])->save();
        $five = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();
        $five->update(['price' => 270, 'wholesale_price' => 140]);
        $other = SimPackage::active()->whereKeyNot($five->id)->where('region', 'local')->firstOrFail();
        $other->update(['wholesale_price' => null]);

        return [$five, $other];
    }

    public function test_the_agent_sets_his_prices_and_keeps_the_difference(): void
    {
        [$five, $other] = $this->pricedPackages();
        $member = $this->member(['balance' => 1000]);

        // He sees our price and his cost, and types his own
        Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->assertSee($five->localized_name)
            ->set('prices.' . $five->id, '200')
            ->call('savePrices')
            ->assertHasNoErrors()
            ->assertSee(__('messages.agency_prices_saved'));

        // His user sees and pays his price (never ours crossed out); a package he did not price keeps ours
        $this->assertEquals(200, $five->fresh()->priceFor($member));
        $this->assertFalse($five->fresh()->isWholesaleFor($member));
        $this->assertEquals((float) $other->price, $other->fresh()->priceFor($member));
        $this->actingAs($member)->get('/ar/sims')->assertOk();

        $order = app(SimOrderService::class)->placeOrder($member, $five->id, '5051234567');
        $this->assertEquals(200, $order->charged_amount);
        $this->assertEquals(140, $order->agency_cost);
        $this->assertEquals(60, $order->agency_profit);
        $this->assertEquals(140, $order->ourPrice());
        $this->assertEquals(800, $member->fresh()->balance);
        $this->assertEquals(1060, $this->owner->fresh()->balance); // his difference
        $this->assertTrue(BalanceTransaction::where('user_id', $this->owner->id)->where('amount', 60)->where('notes', 'like', '%ربح بيع باقة%')->exists());

        // Our group sees our price (what the agent pays us)
        $message = (string) Http::recorded(fn (Request $r) => str_contains($r->url(), 'provider.wakeel.cc'))->last()[0]['message'];
        $this->assertStringContainsString('*140 ₺*', $message);
        $this->assertStringNotContainsString('200 ₺', $message);

        // Refunded: the user gets his 200 back, the agent's 60 is taken back
        app(SimOrderService::class)->reject($order, $this->admin, 'test');
        $this->assertEquals(1000, $member->fresh()->balance);
        $this->assertEquals(1000, $this->owner->fresh()->balance);

        // The agent himself still pays us his wholesale price
        $own = app(SimOrderService::class)->placeOrder($this->owner, $five->id, '5059876543');
        $this->assertEquals(140, $own->charged_amount);
        $this->assertNull($own->agency_profit);

        // His panel: the profit on his users' orders
        app(SimOrderService::class)->placeOrder($member, $five->id, '5051234500');
        Livewire::actingAs($this->owner)->test(MyUsers::class)->call('setTab', 'orders')
            ->assertViewHas('profitTotal', 60.0)
            ->assertSee(__('messages.agency_orders_profit'));
        $this->actingAs($this->owner)->get('/ar/my-users?tab=prices')->assertOk()->assertSee(__('messages.agency_prices_save'));
    }

    public function test_each_customer_can_have_his_own_price_category(): void
    {
        [$five, $other] = $this->pricedPackages();
        $regular = $this->member(['balance' => 1000]);
        $big = $this->member(['name' => 'Big Shop', 'username' => 'big', 'balance' => 1000]);

        $prices = Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->set('prices.' . $five->id, '200')->set('prices.' . $other->id, '500')->call('savePrices')->assertHasNoErrors()
            ->set('newLevelName', 'زبون كبير')->call('createLevel')->assertHasNoErrors();
        $level = AgencyPriceLevel::where('agency_id', $this->agency->id)->where('name', 'زبون كبير')->sole();
        $prices->assertSet('levelId', $level->id)
            ->set('prices.' . $five->id, '170')->call('savePrices')->assertHasNoErrors()
            ->call('toggleMember', $big->id);

        $this->assertSame($level->id, (int) $big->fresh()->agency_price_level_id);
        $this->assertEquals(200, $five->priceFor($regular->fresh()));
        $this->assertEquals(170, $five->priceFor($big->fresh()));
        $this->assertEquals(500, $other->priceFor($big->fresh())); // not priced in his category: the general price

        // The user form puts a user in a category too (only one of this agency's)
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('edit', $regular->id)->set('priceLevelId', (string) $level->id)->call('save')->assertHasNoErrors();
        $this->assertSame($level->id, (int) $regular->fresh()->agency_price_level_id);
        $foreign = AgencyPriceLevel::create(['agency_id' => Agency::create(['name' => 'Ali', 'slug' => 'ali', 'whatsapp' => '905554443322'])->id, 'name' => 'X']);
        Livewire::actingAs($this->owner)->test(MyUsers::class)
            ->call('edit', $regular->id)->set('priceLevelId', (string) $foreign->id)->call('save');
        $this->assertNull($regular->fresh()->agency_price_level_id);

        // Deleting the category sends its users back to the general prices
        $prices->call('selectLevel', $level->id)->call('deleteLevel');
        $this->assertNull($big->fresh()->agency_price_level_id);
        $this->assertEquals(200, $five->priceFor($big->fresh()));
    }

    public function test_a_price_below_his_cost_comes_from_the_agents_balance(): void
    {
        [$five] = $this->pricedPackages();
        $member = $this->member(['balance' => 1000]);
        Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->set('prices.' . $five->id, '100')->call('savePrices')->assertHasNoErrors();

        $order = app(SimOrderService::class)->placeOrder($member, $five->id, '5051234567');
        $this->assertEquals(100, $order->charged_amount);
        $this->assertEquals(-40, $order->agency_profit);
        $this->assertEquals(960, $this->owner->fresh()->balance);

        // Refunded: his 40 comes back
        app(SimOrderService::class)->reject($order, $this->admin, 'test');
        $this->assertEquals(1000, $this->owner->fresh()->balance);

        // He cannot cover it: refused, nothing charged, the user is told to contact his agency (never our number)
        $this->owner->forceFill(['balance' => 10])->save();
        try {
            app(SimOrderService::class)->placeOrder($member, $five->id, '5051234567');
            $this->fail('The order should be refused');
        } catch (\App\Exceptions\SimOrderException $e) {
            $this->assertStringContainsString('+905551112233', $e->getMessage());
        }
        $this->assertEquals(1000, $member->fresh()->balance);
        $this->assertEquals(10, $this->owner->fresh()->balance);
    }

    public function test_prices_are_checked_and_quick_filled(): void
    {
        [$five] = $this->pricedPackages();

        Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->set('prices.' . $five->id, 'abc')->call('savePrices')->assertHasErrors('prices.' . $five->id)
            ->set('prices.' . $five->id, '-5')->call('savePrices')->assertHasErrors('prices.' . $five->id)
            ->set('fillAmount', '50')->set('fillMode', 'amount')->call('fillFromCost')
            ->assertSet('prices.' . $five->id, '190') // his cost 140 + 50
            ->set('fillAmount', '10')->set('fillMode', 'percent')->call('fillFromCost')
            ->assertSet('prices.' . $five->id, '154')
            ->call('savePrices')->assertHasNoErrors()
            ->call('clearPrices')->call('savePrices');
        $this->assertEquals(270, $five->priceFor($this->member(['balance' => 0]))); // none left: our price
    }

    public function test_admin_sets_an_agents_prices_and_nobody_else_can(): void
    {
        [$five] = $this->pricedPackages();

        // Our admin's words say these are the agency's prices to its users, not the agent's wholesale price with us
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->assertSee(__('messages.agencies_prices'))
            ->call('openPrices', $this->agency->id)
            ->assertSee(__('messages.agency_prices_admin_title', ['name' => 'محمد للاتصالات']))
            ->assertSee(__('messages.agency_prices_hint_admin'))
            ->assertSee(__('messages.agency_prices_col_cost_admin'))
            ->assertSee(__('messages.agency_prices_col_yours_admin'))
            ->assertDontSee(__('messages.agency_prices_hint'));
        Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->assertSee(__('messages.agency_prices_hint'))
            ->assertDontSee(__('messages.agency_prices_hint_admin'));
        Livewire::actingAs($this->admin)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->set('prices.' . $five->id, '210')->call('savePrices')->assertHasNoErrors();
        $this->assertEquals(210, $five->priceFor($this->member(['balance' => 0])));

        Livewire::actingAs($this->outsider)->test(PriceList::class, ['agencyId' => $this->agency->id])->assertForbidden();
    }

    public function test_our_figures_count_what_the_agent_pays_us(): void
    {
        [$five] = $this->pricedPackages();
        $member = $this->member(['balance' => 1000]);
        Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->set('prices.' . $five->id, '200')->call('savePrices');
        $order = app(SimOrderService::class)->placeOrder($member, $five->id, '5051234567');
        $order->update(['api_cost' => 120]);

        $this->assertEquals(140, $order->fresh()->ourCharged());
        $this->assertEquals(20, $order->fresh()->profit()); // 140 − 120, not 200 − 120
    }

    public function test_an_agency_owners_account_is_not_deleted_while_he_owns_it(): void
    {
        $member = $this->member(['balance' => 500]);

        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('deleteUser', $this->owner->id)
            ->assertSee(__('messages.agency_owner_cannot_delete', ['name' => $this->owner->name, 'agency' => $this->agency->name]));
        $this->assertFalse($this->owner->fresh()->trashed());

        // His users stay as they are; one of them can be deleted like any account
        Livewire::actingAs($this->admin)->test(UserManagement::class)->call('deleteUser', $member->id);
        $this->assertTrue($member->fresh()->trashed());

        // Once the agency has another owner (or none), the old owner's account can be deleted
        $this->agency->update(['owner_user_id' => null]);
        Livewire::actingAs($this->admin)->test(UserManagement::class)->call('deleteUser', $this->owner->id);
        $this->assertTrue($this->owner->fresh()->trashed());
    }

    public function test_users_of_an_agency_whose_owner_account_was_deleted_still_order(): void
    {
        [$five] = $this->pricedPackages();
        $member = $this->member(['balance' => 1000]);
        AgencyPackagePrice::create(['agency_price_level_id' => AgencyPricing::defaultLevel($this->agency)->id, 'sim_package_id' => $five->id, 'price' => 200]);
        AgencyPricing::forget();

        // Deleted before this protection existed: his users pay our price, nobody is credited
        $this->owner->delete();
        $member = $member->fresh();
        $this->assertNull(AgencyPricing::agentIdFor($member));
        $this->assertEquals(270, $five->fresh()->priceFor($member));

        $order = app(SimOrderService::class)->placeOrder($member, $five->id, '5051234567');
        $this->assertEquals(270, $order->charged_amount);
        $this->assertNull($order->agency_owner_id);
        $this->assertNull($order->agency_profit);
        $this->assertEquals(730, $member->fresh()->balance);
        $this->assertEquals(1000, User::withTrashed()->find($this->owner->id)->balance);
    }

    public function test_an_agent_gets_his_own_wholesale_price_and_the_general_one_stays_for_everyone(): void
    {
        [$five, $other] = $this->pricedPackages(); // normal 270, general wholesale 140
        $this->outsider->forceFill(['is_wholesale' => true])->save();
        $member = $this->member(['balance' => 1000]);
        AgencyPackagePrice::create(['agency_price_level_id' => AgencyPricing::defaultLevel($this->agency)->id, 'sim_package_id' => $five->id, 'price' => 200]);
        AgencyPricing::forget();

        // «الوكالات»: the button, and what he pays now
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->assertSee(__('messages.agency_wholesale_btn'))
            ->assertSee(__('messages.agency_wholesale_summary_general'))
            ->call('openWholesale', $this->agency->id)
            ->assertSee(__('messages.agency_wholesale_title', ['name' => $this->agency->name]));

        // Above our normal price: refused
        $screen = Livewire::actingAs($this->admin)->test(AgentWholesalePrices::class, ['agencyId' => $this->agency->id])
            ->assertSee(__('messages.agency_wholesale_owner_is_wholesale'))
            ->set('prices.' . $five->id, '300')
            ->call('savePrices')
            ->assertHasErrors('prices.' . $five->id)
            ->assertSee(__('messages.agency_wholesale_above_normal'));

        // Quick fill: the general wholesale price minus 10
        $screen->set('fillAmount', '10')->call('fillFromGeneral')->assertSet('prices.' . $five->id, '130')
            ->call('savePrices')->assertHasNoErrors()->assertSee(__('messages.agency_wholesale_saved'));

        // He pays his own price; another wholesale customer keeps the general one
        $this->assertEquals(130, $five->fresh()->priceFor($this->owner->fresh()));
        $this->assertTrue($five->fresh()->isWholesaleFor($this->owner->fresh()));
        $this->assertEquals(140, $five->fresh()->priceFor($this->outsider->fresh()));
        $this->assertEquals(200, $five->fresh()->priceFor($member->fresh())); // his user still pays the agency's price

        // His cost on his user's order is his own price; his own order too
        $order = app(SimOrderService::class)->placeOrder($member, $five->id, '5051234567');
        $this->assertEquals(130, $order->agency_cost);
        $this->assertEquals(70, $order->agency_profit);
        $this->assertEquals(1070, $this->owner->fresh()->balance);
        $own = app(SimOrderService::class)->placeOrder($this->owner->fresh(), $five->id, '5059876543');
        $this->assertEquals(130, $own->charged_amount);
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->assertSee(__('messages.agency_wholesale_special_count', ['count' => $this->agency->wholesalePrices()->count()]));

        // The agent never opens it himself
        Livewire::actingAs($this->owner)->test(AgentWholesalePrices::class, ['agencyId' => $this->agency->id])->assertForbidden();

        // It belongs to the agency: once he no longer owns it, he is back on the general price
        $this->agency->update(['owner_user_id' => null]);
        $this->assertEquals(140, $five->fresh()->priceFor($this->owner->fresh()));

        // Cleared: the general price again
        $this->agency->update(['owner_user_id' => $this->owner->id]);
        Livewire::actingAs($this->admin)->test(AgentWholesalePrices::class, ['agencyId' => $this->agency->id])
            ->call('clearPrices')->call('savePrices')->assertHasNoErrors();
        $this->assertEquals(140, $five->fresh()->priceFor($this->owner->fresh()));
    }

    public function test_users_list_shows_the_agency_and_the_agency_is_taken_off_an_owner_cleanly(): void
    {
        $member = $this->member();
        $level = AgencyPriceLevel::create(['agency_id' => $this->agency->id, 'name' => 'VIP', 'is_default' => false]);
        $member->forceFill(['agency_price_level_id' => $level->id])->save();

        // «الوكالة» column: the owner and his user
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->assertSee(__('messages.users_agency_owner'))
            ->assertSee(__('messages.users_agency_member'))
            ->assertSee($this->agency->name);

        // His edit form: the agency is his (no agency list); saving the form keeps it
        $form = Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->owner->id)
            ->assertSee(__('messages.user_agency_owner_card', ['agency' => $this->agency->name]))
            ->assertSee(__('messages.user_agency_remove'))
            ->set('agency_id', '')
            ->call('saveUser')
            ->assertHasNoErrors();
        $this->assertEquals($this->agency->id, $this->owner->fresh()->agency_id);
        $this->assertEquals($this->owner->id, $this->agency->fresh()->owner_user_id);

        // «إلغاء الوكالة عن هذا الحساب»: he is ours again, the agency stays without an owner, his users stay in it
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->owner->id)
            ->call('removeAgencyFromUser')
            ->assertSee(__('messages.user_agency_removed', ['name' => $this->owner->name, 'agency' => $this->agency->name]))
            ->assertDontSee(__('messages.user_agency_remove'));
        $this->assertNull($this->agency->fresh()->owner_user_id);
        $this->assertNull($this->owner->fresh()->agency_id);
        $this->assertEquals(1000, $this->owner->fresh()->balance);
        $this->assertEquals($this->agency->id, $member->fresh()->agency_id);
        $this->assertNull(AgencyPricing::agentIdFor($member->fresh()));

        // A user moved out of the agency leaves its price category
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $member->id)->set('agency_id', '')->call('saveUser')->assertHasNoErrors();
        $this->assertNull($member->fresh()->agency_id);
        $this->assertNull($member->fresh()->agency_price_level_id);

        // Our staff are never agency accounts
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $member->id)->set('agency_id', (string) $this->agency->id)->set('role', 'Agent')->call('saveUser')
            ->assertHasErrors('agency_id')
            ->assertSet('formTab', 'prices');
        $this->assertNull($member->fresh()->agency_id);
    }

    public function test_the_user_form_is_in_tabs_and_a_failed_save_opens_the_tab_with_the_error(): void
    {
        $form = Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->owner->id)
            ->assertSet('formTab', 'account')
            ->assertSee(__('messages.user_form_tab_account'))
            ->assertSee(__('messages.user_form_tab_balance'))
            ->assertSee(__('messages.user_form_tab_prices'))
            ->assertSee(__('messages.user_form_tab_api'))
            ->assertSee(__('messages.users_agency_owner') . ': ' . $this->agency->name);

        // A bad credit limit while on another tab: the save opens «الرصيد»
        $form->set('formTab', 'prices')->set('name', 'Owner')->set('has_unlimited_balance', false)->set('balance_limit', -5)
            ->call('saveUser')
            ->assertHasErrors('balance_limit')
            ->assertSet('formTab', 'balance');

        // An empty name: «الحساب»
        $form->set('balance_limit', 0)->set('name', '')->call('saveUser')
            ->assertHasErrors('name')
            ->assertSet('formTab', 'account');

        // A new account starts on the first tab, without the API one
        $form->call('closeModal')->call('createNewUser')
            ->assertSet('formTab', 'account')
            ->assertDontSee(__('messages.user_form_tab_api'));
    }

    public function test_the_users_delete_button_works_from_any_tab(): void
    {
        $member = $this->member();

        // Its confirmation is on the button itself: a script pushed by the list never ran when the list was opened
        // from another tab of the dashboard, so «حذف» did nothing
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->assertSeeHtml('$wire.deleteUser(' . $member->id . ')')
            ->assertDontSeeHtml('confirmDeletion(')
            ->call('deleteUser', $member->id)
            ->assertSee(__('messages.user_deleted'));
        $this->assertSoftDeleted($member);

        Livewire::actingAs($this->outsider)->test(UserManagement::class)->call('deleteUser', $this->owner->id)->assertForbidden();
        $this->assertNotSoftDeleted($this->owner);
    }

    public function test_the_quick_fill_says_what_it_does(): void
    {
        Livewire::actingAs($this->admin)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->assertSee(__('messages.agency_prices_quick_fill_title'))
            ->assertSee(__('messages.agency_prices_quick_fill_admin'))
            ->assertSee(__('messages.agency_prices_quick_fill_example_admin'));
        Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id])
            ->assertSee(__('messages.agency_prices_quick_fill'))
            ->assertSee(__('messages.agency_prices_quick_fill_example'))
            ->assertDontSee(__('messages.agency_prices_quick_fill_example_admin'));

        Livewire::actingAs($this->admin)->test(AgentWholesalePrices::class, ['agencyId' => $this->agency->id])
            ->assertSee(__('messages.agency_wholesale_quick_fill'))
            ->assertSee(__('messages.agency_wholesale_quick_fill_example'));
    }
}
