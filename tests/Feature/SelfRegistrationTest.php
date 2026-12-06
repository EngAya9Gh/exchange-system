<?php

namespace Tests\Feature;

use App\Exceptions\SimOrderException;
use App\Livewire\Admin\BillPaymentsDashboard;
use App\Livewire\Admin\UserManagement;
use App\Livewire\Customer\DepositFunds;
use App\Livewire\Customer\NewTransferRequest;
use App\Models\Agency;
use App\Models\DepositRequest;
use App\Models\SimOrder;
use App\Models\SimPackage;
use App\Models\Transfer;
use App\Models\User;
use App\Notifications\NewViewOnlyAccountNotification;
use App\Services\BillPaymentManager;
use App\Services\SimOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** «إنشاء حساب» (owner, 2026-12-06): a visitor registers with his email and a password; view only until activated */
class SelfRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['provider.wakeel.cc/*' => Http::response(['status' => true], 200)]);
        config(['services.kontor.dealer_code' => null, 'services.kontor.password' => null]);
        Notification::fake();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        RateLimiter::clear('register:127.0.0.1');

        Permission::findOrCreate('manage_users', 'web');
        Permission::findOrCreate('manage_sims', 'web');
        Permission::findOrCreate('receive_telegram_alerts', 'web');
        Role::findOrCreate('Super Admin', 'web')->givePermissionTo(['manage_users', 'manage_sims']);
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->admin->assignRole('Super Admin');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ROUTING_LOCALE');
    }

    protected function register(string $email = 'Visitor.One@Gmail.com', string $password = 'secret-123', ?string $confirm = null)
    {
        return Volt::test('pages.auth.register')
            ->set('name', 'Visitor')
            ->set('email', $email)
            ->set('password', $password)
            ->set('password_confirmation', $confirm ?? $password)
            ->call('register');
    }

    protected function visitor(): User
    {
        $this->register()->assertHasNoErrors();
        auth()->logout();

        return User::where('email', 'visitor.one@gmail.com')->sole();
    }

    protected function package(): SimPackage
    {
        return SimPackage::where('price', 270)->where('sim_type', 'physical')->where('is_fast', false)->firstOrFail();
    }

    public function test_the_login_page_offers_registration_ours_only(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee(__('messages.login_register_button'))
            ->assertSee(route('register'), false)
            ->assertSee(__('messages.login_username_or_email'));
        $this->get('/register')->assertOk()->assertSee(__('messages.register_title'));

        // Under an agency's link: no registration (its users are opened by the agency)
        Agency::create(['name' => 'محمد للاتصالات', 'slug' => 'mohammed', 'whatsapp' => '905551112233']);
        $this->get('/login?a=mohammed')->assertOk()->assertDontSee(__('messages.login_register_button'));
        $this->get('/register?a=mohammed')->assertRedirect();
    }

    public function test_registering_opens_a_view_only_customer_account(): void
    {
        $this->register()->assertHasNoErrors()->assertRedirect(route('apps', absolute: false));

        $user = User::where('email', 'visitor.one@gmail.com')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->isViewOnly());
        $this->assertTrue($user->hasRole('Customer'));
        $this->assertSame('visitor.one', $user->username);
        $this->assertEquals(0, $user->balance);
        $this->assertFalse((bool) $user->is_wholesale); // retail prices
        $this->assertNull($user->agency_id);
        Notification::assertSentTo($this->admin, NewViewOnlyAccountNotification::class);

        // A second one with the same name before the @: its own username
        $this->register('visitor.one@hotmail.com')->assertHasNoErrors();
        $this->assertSame('visitor.one2', User::where('email', 'visitor.one@hotmail.com')->value('username'));
    }

    public function test_the_form_is_checked(): void
    {
        User::factory()->create(['email' => 'taken@gmail.com']);
        $this->register('Taken@Gmail.com')->assertHasErrors('email')->assertSee(__('messages.register_email_taken'));
        $this->register('not-an-email')->assertHasErrors('email');
        $this->register(password: 'secret-123', confirm: 'other-123')->assertHasErrors('password');
        $this->register(password: 'short', confirm: 'short')->assertHasErrors('password');
        $this->assertGuest();
        $this->assertSame(0, User::where('view_only', true)->count());
    }

    public function test_one_connection_opens_a_few_accounts_at_most(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->register("v{$i}@gmail.com")->assertHasNoErrors();
            auth()->logout();
        }
        $this->register('v6@gmail.com')->assertHasErrors('email')->assertSee(__('messages.register_too_many'));
        $this->assertSame(5, User::where('view_only', true)->count());
    }

    public function test_it_signs_in_with_its_email_or_its_username(): void
    {
        $this->visitor();

        $this->post('/login', ['username' => 'VISITOR.ONE@gmail.com', 'password' => 'secret-123'])->assertRedirect(route('apps', absolute: false));
        $this->assertAuthenticated();
        auth()->logout();

        $this->post('/login', ['username' => 'visitor.one', 'password' => 'secret-123'])->assertRedirect(route('apps', absolute: false));
        $this->assertAuthenticated();
        auth()->logout();

        $this->post('/login', ['username' => 'visitor.one@gmail.com', 'password' => 'wrong-pass'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_a_view_only_account_sees_everything_and_places_nothing(): void
    {
        $user = $this->visitor();
        $user->update(['balance' => 5000]);
        $this->actingAs($user);

        // Sees the screens, with a note on how to get activated
        $this->get(route('apps'))->assertOk()->assertSee(__('messages.view_only_banner_title'));
        $this->get(route('sims.dashboard'))->assertOk()->assertSee(__('messages.view_only_banner_text'));
        $this->get(route('dashboard'))->assertOk()->assertSee(__('messages.view_only_banner_title'));

        // Packages: refused before any charge
        try {
            app(SimOrderService::class)->placeOrder($user, $this->package()->id, '5051234567');
            $this->fail('Expected a view_only refusal');
        } catch (SimOrderException $e) {
            $this->assertSame('view_only', $e->errorCode);
        }
        $this->assertSame(0, SimOrder::count());

        // Transfers, deposits, bills
        Livewire::actingAs($user)->test(NewTransferRequest::class)
            ->set('recipient_name', 'Ali')->set('recipient_phone', '01012345678')->set('destination', 'Cairo')->set('amount', 100)
            ->call('submitRequest')->assertHasErrors('amount');
        $this->assertSame(0, Transfer::count());

        Livewire::actingAs($user)->test(DepositFunds::class)->set('amount', 100)->call('submit')->assertHasErrors('amount');
        $this->assertSame(0, DepositRequest::count());

        $this->assertFalse(app(BillPaymentManager::class)->processPayment($user->fresh(), 1, '123', 50)['success']);
        Livewire::actingAs($user)->test(BillPaymentsDashboard::class)->call('sorgula')->assertSee(__('messages.view_only_blocked'));

        $this->assertEquals(5000, $user->fresh()->balance);
    }

    public function test_our_team_activates_it_from_the_users_list(): void
    {
        $user = $this->visitor();

        $list = Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->assertSee(__('messages.view_only_badge'))
            ->assertSee('visitor.one@gmail.com')
            ->call('toggleViewOnly', $user->id)
            ->assertSee(__('messages.view_only_activated', ['name' => $user->name]));
        $this->assertFalse($user->fresh()->isViewOnly());

        // Now it orders like any customer
        $user->update(['balance' => 1000]);
        app(SimOrderService::class)->placeOrder($user->fresh(), $this->package()->id, '5051234567');
        $this->assertSame(1, SimOrder::count());

        // Its edit form can make it view only again
        $list->call('editUser', $user->id)->assertSet('view_only', false)
            ->set('view_only', true)->call('saveUser')->assertHasNoErrors();
        $this->assertTrue($user->fresh()->isViewOnly());

        // Only our team
        $outsider = User::factory()->create();
        $outsider->assignRole('Customer');
        Livewire::actingAs($outsider)->test(UserManagement::class)->call('toggleViewOnly', $user->id)->assertForbidden();
    }
}
