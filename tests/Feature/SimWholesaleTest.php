<?php

namespace Tests\Feature;

use App\Livewire\Admin\UserManagement;
use App\Livewire\Sim\BuyPackage;
use App\Livewire\Sim\PackagesManager;
use App\Models\SimOrder;
use App\Models\SimPackage;
use App\Models\User;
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
 * «حساب جملة» (owner, 2026-11-30): a wholesale customer sees and pays each package's wholesale price,
 * from his balance like any order; everyone else, and packages without one, keep the normal price.
 */
class SimWholesaleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $shop;
    protected User $wholesaler;
    protected SimPackage $fiveGb;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('manage_users', 'web');
        Permission::findOrCreate('receive_telegram_alerts', 'web');
        Role::findOrCreate('Super Admin', 'web')->givePermissionTo(['manage_users', Permission::findOrCreate('manage_sims', 'web')]);
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->admin->assignRole('Super Admin');
        $this->shop = User::factory()->create(['name' => 'Shop', 'balance' => 1000]);
        $this->shop->assignRole('Customer');
        $this->wholesaler = User::factory()->create(['name' => 'Mohammed', 'balance' => 1000, 'is_wholesale' => true]);
        $this->wholesaler->assignRole('Customer');

        // No supplier connected: orders stay manual (WhatsApp group only)
        config([
            'services.kontor.dealer_code' => null, 'services.kontor.password' => null,
            'services.telekomtl.dealer_code' => null, 'services.telekomtl.password' => null,
            'whatsapp.providers.wakeel.api_key' => 'test-key',
        ]);
        Http::preventStrayRequests();
        Http::fake(['provider.wakeel.cc/*' => Http::response(['status' => true])]);

        $this->fiveGb = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();
    }

    protected function groupMessage(): string
    {
        return (string) Http::recorded(fn (Request $r) => str_contains($r->url(), 'provider.wakeel.cc'))->last()[0]['message'];
    }

    public function test_the_owners_wholesale_list_is_set_on_the_turkey_line_packages(): void
    {
        $this->assertSame([
            'FİZİKSEL Turkiye_5gb_30gun' => 140.0,
            'FİZİKSEL Turkiye_10gb_30gun' => 200.0,
            'FİZİKSEL Turkiye_20gb_30gun' => 330.0,
            'FİZİKSEL Turkiye_50gb_30gun' => 620.0,
            'FİZİKSEL Turkiye_50gb_180gun' => 800.0,
            'FİZİKSEL Turkiye_100gb_30gun' => 1300.0,
            'TURKTELEKOM_LINE_25gb_30gun' => 0.0,     // not in the owner's list
            'TURKTELEKOM_LINE_30gb_30gun' => 500.0,   // his 30 GB price, set when the package was added (2026-12-03)
        ], SimPackage::where('region', 'local')->where('sim_type', 'physical')->where('is_fast', false)->ordered()->get()
            ->mapWithKeys(fn ($p) => [$p->supplier_code => (float) $p->wholesale_price])->all());

        // Not in the owner's list: eSIM, fast (HIZLI) and Europe packages
        $this->assertSame(0, SimPackage::whereNotNull('wholesale_price')->where(fn ($q) => $q->where('sim_type', 'esim')->orWhere('is_fast', true)->orWhere('region', 'europe'))->count());
    }

    public function test_a_wholesale_customer_sees_and_pays_the_wholesale_price(): void
    {
        $component = Livewire::actingAs($this->wholesaler)->test(BuyPackage::class)
            ->assertSee(__('messages.sim_wholesale_account_on'))
            ->assertSee(__('messages.sim_wholesale_price'))
            ->assertSee(__('messages.sim_category_from', ['price' => '140']))   // «تبدأ من» uses his prices
            ->call('selectPackage', $this->fiveGb->id)
            ->assertSee(__('messages.sim_will_be_deducted', ['amount' => '140']))
            ->set('phoneNumber', '51234567')
            ->call('placeOrder')
            ->assertHasNoErrors();

        $order = SimOrder::sole();
        $this->assertEquals(140, $order->price);
        $this->assertEquals(140, $order->charged_amount);
        $this->assertTrue($order->wholesale);
        $this->assertEquals(860, $this->wholesaler->fresh()->balance);       // from his balance, as usual
        $this->assertStringContainsString('140 ₺* (' . __('messages.sim_group_wholesale_price', [], 'ar') . ')', $this->groupMessage());
        $component->assertSee('140 ₺');                                        // confirmation window
    }

    public function test_others_and_packages_without_a_wholesale_price_keep_the_normal_price(): void
    {
        // A normal shop: 270, no wholesale wording
        Livewire::actingAs($this->shop)->test(BuyPackage::class)
            ->assertDontSee(__('messages.sim_wholesale_account_on'))
            ->assertDontSee(__('messages.sim_wholesale_price'))
            ->call('selectPackage', $this->fiveGb->id)
            ->set('phoneNumber', '51234567')
            ->call('placeOrder')
            ->assertHasNoErrors();
        $this->assertEquals(270, SimOrder::sole()->price);
        $this->assertFalse(SimOrder::sole()->wholesale);
        $this->assertStringNotContainsString(__('messages.sim_group_wholesale_price', [], 'ar'), $this->groupMessage());

        // The wholesaler on a package with no wholesale price (eSIM 5 GB, 350)
        $esim = SimPackage::where('supplier_code', 'E-SİM Turkiye_5gb_30gun')->firstOrFail();
        Livewire::actingAs($this->wholesaler)->test(BuyPackage::class)
            ->call('selectPackage', $esim->id)
            ->set('phoneNumber', '5321234567')
            ->call('placeOrder')
            ->assertHasNoErrors();
        $order = SimOrder::latest('id')->first();
        $this->assertEquals(350, $order->price);
        $this->assertFalse($order->wholesale);

        // A wholesale price above the normal one is never used
        $this->fiveGb->update(['wholesale_price' => 300]);
        $this->assertEquals(270, $this->fiveGb->fresh()->priceFor($this->wholesaler));
    }

    public function test_admin_switches_an_account_to_wholesale_in_one_click(): void
    {
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->assertSee(__('messages.wholesale_turn_on'))
            ->call('toggleWholesale', $this->shop->id)
            ->assertSee(__('messages.wholesale_turned_on', ['name' => 'Shop']));
        $this->assertTrue($this->shop->fresh()->is_wholesale);
        $this->assertEquals(140, $this->fiveGb->priceFor($this->shop->fresh()));

        // … and back, from the edit form
        $this->shop->update(['username' => 'shop1']); // required by the user form
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->shop->id)
            ->assertSet('is_wholesale', true)
            ->set('is_wholesale', false)
            ->call('saveUser')
            ->assertHasNoErrors();
        $this->assertFalse($this->shop->fresh()->is_wholesale);

        // Only admins can switch it
        Livewire::actingAs($this->shop)->test(UserManagement::class)->call('toggleWholesale', $this->shop->id)->assertForbidden();
        $this->assertFalse($this->shop->fresh()->is_wholesale);
    }

    public function test_the_packages_screen_sets_the_wholesale_price_and_warns_below_cost(): void
    {
        $twenty = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_20gb_30gun')->firstOrFail();

        Livewire::actingAs($this->admin)->test(PackagesManager::class)
            ->assertSee('🏷️ 330 ₺')                                           // shown in the list
            ->call('edit', $twenty->id)
            ->assertSet('wholesalePrice', 330.0)
            // telekomtl (Türk Telekom 20 GB) costs 349: the owner's 330 loses 19 on every wholesale order
            ->assertSee(__('messages.sim_wholesale_below_cost', ['supplier' => 'telekomtl', 'cost' => '349', 'amount' => '19']))
            ->assertDontSee(__('messages.sim_wholesale_below_cost', ['supplier' => 'kontor86', 'cost' => '325', 'amount' => '5']))
            ->assertSet('formTab', 'basic')
            ->set('wholesalePrice', 600)
            ->call('save')
            ->assertHasErrors(['wholesalePrice'])                               // above the normal 550
            ->assertSet('formTab', 'pricing')                                   // the dialog opens the tab with the error
            ->assertSee(__('messages.sim_form_has_errors'))
            ->set('wholesalePrice', 360)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertEquals(360, $twenty->fresh()->wholesale_price);

        // Empty = no wholesale price
        Livewire::actingAs($this->admin)->test(PackagesManager::class)
            ->call('edit', $twenty->id)
            ->set('wholesalePrice', '')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertNull($twenty->fresh()->wholesale_price);
    }

    public function test_a_failed_save_opens_the_dialog_tab_with_the_error(): void
    {
        // Incomplete supplier key → «الربط بالموردين»
        Livewire::actingAs($this->admin)->test(PackagesManager::class)
            ->call('edit', $this->fiveGb->id)
            ->set('tkCode', '')
            ->call('save')
            ->assertHasErrors(['tkCode'])
            ->assertSet('formTab', 'suppliers');

        // Missing size → «الباقة»
        Livewire::actingAs($this->admin)->test(PackagesManager::class)
            ->call('create')
            ->set('formTab', 'suppliers')
            ->set('price', 100)
            ->call('save')
            ->assertHasErrors(['dataGb'])
            ->assertSet('formTab', 'basic');
    }

    public function test_partner_api_lists_the_wholesale_price_for_a_wholesale_account(): void
    {
        $key = $this->wholesaler->issueApiToken();
        $this->wholesaler->update(['api_enabled' => true]);

        $packages = collect($this->json('GET', '/api/v1/packages', [], ['Authorization' => 'Bearer ' . $key])->assertOk()->json('packages'));
        $this->assertEquals(140, $packages->firstWhere('id', $this->fiveGb->id)['price']);

        $this->wholesaler->update(['is_wholesale' => false]);
        $packages = collect($this->json('GET', '/api/v1/packages', [], ['Authorization' => 'Bearer ' . $key])->assertOk()->json('packages'));
        $this->assertEquals(270, $packages->firstWhere('id', $this->fiveGb->id)['price']);
    }
}
