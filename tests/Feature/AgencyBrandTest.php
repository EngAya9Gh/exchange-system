<?php

namespace Tests\Feature;

use App\Livewire\Admin\AgenciesManager;
use App\Livewire\Admin\UserManagement;
use App\Models\Agency;
use App\Models\SimPackage;
use App\Models\User;
use App\Services\SimOrderService;
use App\Support\Brand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * «الوكالات» (owner, 2026-12-03): an agency's users see ITS name, logo and WhatsApp number instead of ours;
 * prices, balances (topped up by us) and orders stay ours.
 */
class AgencyBrandTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ours;
    protected User $theirs;
    protected Agency $agency;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar'); // registers the localized routes under /ar
        parent::setUp();

        Notification::fake();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('manage_users', 'web');
        Permission::findOrCreate('receive_telegram_alerts', 'web');
        Role::findOrCreate('Super Admin', 'web')->givePermissionTo('manage_users');
        Role::findOrCreate('Customer', 'web');

        $this->agency = Agency::create(['name' => 'محمد للاتصالات', 'slug' => 'mohammed', 'whatsapp' => '905551112233']);
        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->admin->assignRole('Super Admin');
        $this->ours = User::factory()->create(['name' => 'Our Shop', 'balance' => 1000]);
        $this->ours->assignRole('Customer');
        $this->theirs = User::factory()->create(['name' => 'Their Shop', 'balance' => 1000, 'agency_id' => $this->agency->id]);
        $this->theirs->assignRole('Customer');

        config([
            'services.kontor.dealer_code' => null,
            'services.kontor.password' => null,
            'services.telekomtl.dealer_code' => null,
            'services.telekomtl.password' => null,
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

    public function test_brand_follows_the_users_agency(): void
    {
        $this->assertNull(Brand::of($this->ours));
        $this->assertSame('محمد للاتصالات', Brand::name(Brand::of($this->theirs), false));
        $this->assertSame('905551112233', Brand::whatsapp(Brand::of($this->theirs), false));
        $this->assertSame(Brand::DEFAULT_WHATSAPP, Brand::whatsapp(Brand::of($this->ours), false));

        // A disabled agency keeps its brand (its users never see ours), but its accounts are not available
        $this->agency->update(['is_active' => false]);
        $this->assertSame('محمد للاتصالات', Brand::name(Brand::of($this->theirs->fresh()), false));
        $this->assertFalse($this->theirs->fresh()->isAvailable());
        $this->assertTrue($this->ours->fresh()->isAvailable());

        $this->assertSame('905392065497', Agency::normalizeWhatsapp('+90 539 206 54 97'));
        $this->assertSame('905392065497', Agency::normalizeWhatsapp('0539 206 54 97'));
        $this->assertSame('306945232316', Agency::normalizeWhatsapp('+30 694 523 2316')); // a Greek number (ours since 2026-12-11)
    }

    public function test_agency_link_sets_the_brand_for_guests(): void
    {
        // The agency's link opens its own sign-in page; an unknown one opens ours
        $this->get('/a/mohammed')->assertRedirect('/login?a=mohammed')->assertCookieMissing(Brand::COOKIE);
        $this->get('/a/unknown')->assertRedirect('/login');

        // The agency's sign-in page says its name, not ours, and its links keep it
        $this->get('/login?a=mohammed')->assertOk()->assertSee('محمد للاتصالات')->assertDontSee('Teacher VC')
            ->assertSee('forgot-password?a=mohammed', false);
        $this->get('/forgot-password?a=mohammed')->assertOk()->assertSee('wa.me/905551112233', false)
            ->assertSee('login?a=mohammed', false);

        // The shared balance-check link carries the agency: its WhatsApp, not ours
        $this->get('/ar/sim-balance?a=mohammed')->assertOk()->assertSee('wa.me/905551112233', false)->assertDontSee('306945232316');
    }

    /** (owner, 2026-12-05) Our main address /login always shows ours, even on a browser an agency's user used */
    public function test_main_login_page_always_shows_our_brand(): void
    {
        $this->get('/login')->assertOk()->assertSee('Teacher VC')->assertDontSee('محمد للاتصالات');

        // The agency remembered on this browser (its user signed in here before) changes nothing on our page …
        $this->agency->update(['logo_path' => 'storage/agencies/m.png', 'color' => '#2563eb']);
        Brand::forgetCache();
        $this->withCookie(Brand::COOKIE, 'mohammed')->get('/login')
            ->assertOk()->assertSee('Teacher VC')->assertDontSee('محمد للاتصالات')->assertDontSee('905551112233')
            ->assertDontSee('agency-logo', false)->assertDontSee('--brand-600', false);
        Brand::forgetCache();
        $this->get('/login?a=mohammed')->assertSee('agency-logo', false)->assertSee('--brand-600', false);
        Brand::forgetCache();
        $this->withCookie(Brand::COOKIE, 'mohammed')->get('/forgot-password')
            ->assertOk()->assertSee('wa.me/306945232316', false)->assertDontSee('905551112233');

        // … it only sends him back to his agency's sign-in page when his session has ended
        $this->withCookie(Brand::COOKIE, 'mohammed')->get('/ar/sims')->assertRedirect('/login?a=mohammed');
        $this->defaultCookies = [];
        $this->get('/ar/sims')->assertRedirect('/login');
    }

    public function test_a_livewire_update_keeps_the_agency_of_the_page_it_came_from(): void
    {
        $update = fn(string $referer) => $this->app->instance('request', \Illuminate\Http\Request::create(
            '/livewire/update',
            'POST',
            server: ['HTTP_X_LIVEWIRE' => '1', 'HTTP_REFERER' => $referer]
        ));

        $update('http://localhost/ar/sim-balance?a=mohammed');
        $this->assertSame('mohammed', Brand::guestAgency()?->slug);

        // Our plain page, or a page of another site: ours
        $update('http://localhost/ar/sim-balance');
        $this->assertNull(Brand::guestAgency());
        $update('https://elsewhere.example/?a=mohammed');
        $this->assertNull(Brand::guestAgency());
    }

    public function test_signing_in_remembers_the_agency_and_signing_out_returns_to_its_page(): void
    {
        $this->theirs->forceFill(['username' => 'their-shop'])->save();
        $this->ours->forceFill(['username' => 'our-shop'])->save();

        // The agency's user: remembered, and signing out leads to his agency's sign-in page
        $this->post('/login', ['username' => 'their-shop', 'password' => 'password'])
            ->assertRedirect(route('apps', absolute: false))->assertCookie(Brand::COOKIE, 'mohammed');
        Volt::test('logout-button')->call('logout')->assertRedirect('/login?a=mohammed');
        $this->assertGuest();

        // Our customer (or our staff) on the same browser: forgotten, and signing out leads to ours
        $this->post('/login', ['username' => 'our-shop', 'password' => 'password'])
            ->assertRedirect(route('apps', absolute: false))->assertCookieExpired(Brand::COOKIE);
        Volt::test('logout-button')->call('logout')->assertRedirect('/login');

        $this->actingAs($this->theirs)->get('/force-logout')->assertRedirect('/login?a=mohammed');
        $this->actingAs($this->ours)->get('/force-logout')->assertRedirect('/login');

        // A disabled agency's user is told on his agency's page (its number, never ours)
        $this->agency->update(['is_active' => false]);
        $this->actingAs($this->theirs->fresh())->get('/ar/sims')->assertRedirect('/login?a=mohammed');
    }

    public function test_dashboard_shows_the_agency_name_to_its_users_only(): void
    {
        $this->actingAs($this->theirs)->get('/ar/sims')->assertOk()->assertSee('محمد للاتصالات');
        $this->actingAs($this->ours)->get('/ar/sims')->assertOk()->assertDontSee('محمد للاتصالات');
    }

    public function test_orders_of_agency_users_are_ours_and_the_group_sees_the_agency(): void
    {
        $package = SimPackage::where('supplier_code', 'FİZİKSEL Turkiye_5gb_30gun')->firstOrFail();
        $order = app(SimOrderService::class)->placeOrder($this->theirs, $package->id, '5051234567');

        $this->assertEquals(270, $order->price);                              // same price
        $this->assertEquals(730, $this->theirs->fresh()->balance);            // his own balance, topped up by us
        $message = (string) Http::recorded(fn(Request $r) => str_contains($r->url(), 'provider.wakeel.cc'))->last()[0]['message'];
        $this->assertStringContainsString('🏷️ الوكالة: محمد للاتصالات', $message);

        app(SimOrderService::class)->placeOrder($this->ours, $package->id, '5051234568');
        $message = (string) Http::recorded(fn(Request $r) => str_contains($r->url(), 'provider.wakeel.cc'))->last()[0]['message'];
        $this->assertStringNotContainsString('🏷️', $message);
    }

    public function test_admin_manages_agencies_and_links_users(): void
    {
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->assertSee('محمد للاتصالات')
            ->assertSee('/a/mohammed')
            ->assertSee(__('messages.agency_users_count', ['count' => 1]))
            ->call('create')
            ->set('ownerMode', 'existing') // no owner yet
            ->set('name', 'Ali Telekom')
            ->set('whatsapp', '0555 444 33 22')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('/a/ali-telekom');
        $ali = Agency::where('slug', 'ali-telekom')->sole();
        $this->assertSame('905554443322', $ali->whatsapp);

        // A taken link is refused; a typed link word is cleaned
        Livewire::actingAs($this->admin)->test(AgenciesManager::class)
            ->call('create')->set('ownerMode', 'existing')->set('name', 'أحمد')->set('whatsapp', '12')->call('save')
            ->assertHasErrors(['whatsapp'])
            ->set('whatsapp', '905554443322')
            ->set('slug', 'mohammed')->call('save')
            ->assertHasErrors(['slug'])
            ->set('slug', 'Ahmad 1')->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(Agency::where('slug', 'ahmad-1')->exists());

        // «إدارة المستخدمين»: link a user to an agency, and back to ours
        $this->ours->update(['username' => 'ourshop']);
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->assertSee('محمد للاتصالات')
            ->call('editUser', $this->ours->id)
            ->set('agency_id', (string) $ali->id)
            ->call('saveUser')
            ->assertHasNoErrors();
        $this->assertSame($ali->id, $this->ours->fresh()->agency_id);
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->ours->id)
            ->assertSet('agency_id', (string) $ali->id)
            ->set('agency_id', '')
            ->call('saveUser');
        $this->assertNull($this->ours->fresh()->agency_id);

        // Customers cannot open the agencies screen
        Livewire::actingAs($this->ours)->test(AgenciesManager::class)->assertForbidden();
    }

    public function test_transfer_receipt_carries_the_agency_whatsapp(): void
    {
        $brand = Brand::of($this->theirs);
        $html = view('components.brand-logo', ['agency' => $brand, 'attributes' => new \Illuminate\View\ComponentAttributeBag(['class' => 'h-10'])])->render();
        $this->assertStringContainsString('محمد للاتصالات', $html);     // no logo → the name
        $this->assertStringNotContainsString('logo.png', $html);

        $this->agency->update(['logo_path' => 'storage/agencies/m.png']);
        $html = view('components.brand-logo', ['agency' => $this->agency->fresh(), 'attributes' => new \Illuminate\View\ComponentAttributeBag(['class' => 'h-10'])])->render();
        $this->assertStringContainsString('/agency-logo/' . $this->agency->id, $html);
    }
}
