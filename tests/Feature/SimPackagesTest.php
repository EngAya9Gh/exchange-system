<?php

namespace Tests\Feature;

use App\Exceptions\SimOrderException;
use App\Livewire\Public\SimBalance;
use App\Livewire\Sim\BuyPackage;
use App\Livewire\Sim\Orders;
use App\Livewire\Sim\PackagesManager;
use App\Models\BalanceTransaction;
use App\Models\SimOrder;
use App\Models\SimPackage;
use App\Models\User;
use App\Notifications\NewSimOrderNotification;
use App\Notifications\Channels\TelegramChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\SimOrderStatusNotification;
use App\Services\SimBalanceLookupService;
use App\Services\SimOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SimPackagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;
    protected SimOrderService $service;

    protected function setUp(): void
    {
        // Register the localized routes under /ar (mcamara reads this when the URL has no locale segment)
        putenv('ROUTING_LOCALE=ar');

        parent::setUp();

        // Never reach the real WhatsApp group from tests (.env holds the real Wakeel key)
        Http::preventStrayRequests();
        Http::fake(['provider.wakeel.cc/*' => Http::response(['status' => true], 200)]);
        config(['whatsapp.providers.wakeel.api_key' => 'test-key']);
        config(['services.kontor.dealer_code' => null, 'services.kontor.password' => null]); // never call kontor86 here

        //
        Notification::fake();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findOrCreate('Super Admin', 'web')->givePermissionTo('manage_sims');
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->admin->assignRole('Super Admin');

        $this->customer = User::factory()->create(['name' => 'Shop', 'balance' => 1000]);
        $this->customer->assignRole('Customer');

        $this->service = app(SimOrderService::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ROUTING_LOCALE');
    }

    protected function package(int $price): SimPackage
    {
        // Physical packages (the eSIM ones share some prices: 350, 550, 900)
        return SimPackage::where('price', $price)->where('sim_type', 'physical')->where('is_fast', false)->firstOrFail();
    }

    public function test_initial_price_list_is_seeded_in_arabic_and_turkish(): void
    {
        $this->assertSame(36, SimPackage::count());
        $this->assertSame(5, SimPackage::where('is_fast', true)->where('is_active', true)->count()); // HIZLI, on sale at the owner's prices (2026-11-26)
        $this->assertSame(20, SimPackage::where('sim_type', 'esim')->count()); // Turkey E-SİM: 5 Tele CARD (2026-11-13) + 7 Türk Telekom (2026-11-22) + 6 Turkcell + 2 Vodafone (2026-12-01)
        $this->assertSame(0, SimPackage::where('sim_type', 'esim')->where('region', 'europe')->count());
        $this->assertSame(33, SimPackage::where('region', 'local')->count());
        $this->assertSame(3, SimPackage::where('region', 'europe')->count());

        // 350 ₺ is the physical 10 GB package (FİZİKSEL Turkiye_10gb_30gun)
        $tenGb = $this->package(350);
        $this->assertSame('physical', $tenGb->sim_type);
        $this->assertSame(10, $tenGb->data_gb);
        $this->assertSame('باقة ترك تلكوم 10 جيجا - 30 يوم (فيزيائية)', $tenGb->name_ar);
        $this->assertSame('Türk Telekom 10 GB - 30 Gün (Fiziksel)', $tenGb->name_tr);
        $this->assertSame('FİZİKSEL Turkiye_20gb_30gun', $this->package(550)->supplier_code);

        $this->assertSame(180, $this->package(1100)->validity_days);

        // Network names as on the supplier panel
        $this->assertSame(10, SimPackage::where('region', 'local')->where('network_name', 'Tele CARD')->count()); // 5 Tele CARD eSIM + 5 HIZLI
        // Turkey physical lines are shown as «Türk Telekom» (owner, 2026-12-01); the fast ones stay Tele CARD
        $this->assertSame(8, SimPackage::where('region', 'local')->where('sim_type', 'physical')->where('network_name', 'Türk Telekom')->count()); // + 25 / 30 GB (2026-12-03)
        $this->assertSame(3, SimPackage::where('region', 'europe')->where('network_name', 'eSIM')->count());
        $this->assertSame([270, 350, 550, 600, 600, 900, 1100, 1400], SimPackage::where('region', 'local')->where('sim_type', 'physical')->where('is_fast', false)->ordered()->pluck('price')->map(fn($p) => (int) $p)->all());
        $this->assertSame([350, 400, 550, 1200, 900], SimPackage::where('region', 'local')->where('sim_type', 'esim')->where('network_name', 'Tele CARD')->ordered()->pluck('price')->map(fn($p) => (int) $p)->all());
        $this->assertSame([500, 750, 1000], SimPackage::where('region', 'europe')->ordered()->pluck('price')->map(fn($p) => (int) $p)->all());
    }

    public function test_order_deducts_balance_logs_transaction_and_notifies_managers(): void
    {
        $order = $this->service->placeOrder($this->customer, $this->package(270)->id, '05321234567', 'Ahmad', 'urgent');

        $this->assertSame(SimOrder::STATUS_COMPLETED, $order->status); // activated instantly
        $this->assertNotNull($order->processed_at);
        $this->assertNull($order->processed_by);
        $this->assertStringStartsWith('SIM', $order->order_number);
        $this->assertEquals(270, $order->charged_amount);
        $this->assertEquals(730, $this->customer->fresh()->balance);

        $tx = BalanceTransaction::where('user_id', $this->customer->id)->sole();
        $this->assertSame('withdrawal', $tx->type);
        $this->assertEquals(-270, $tx->amount);
        $this->assertEquals(1000, $tx->balance_before);
        $this->assertEquals(730, $tx->balance_after);

        Notification::assertSentTo($this->admin, NewSimOrderNotification::class);
        Notification::assertNotSentTo($this->customer, NewSimOrderNotification::class);
        Notification::assertNotSentTo($this->customer, SimOrderStatusNotification::class); // they already see success on screen
    }

    public function test_insufficient_balance_rejects_order_without_side_effects(): void
    {
        $this->customer->update(['balance' => 100]);

        try {
            $this->service->placeOrder($this->customer, $this->package(270)->id, '05321234567');
            $this->fail('Expected SimOrderException');
        } catch (SimOrderException $e) {
            $this->assertSame(__('messages.sim_insufficient_balance'), $e->getMessage());
        }

        $this->assertSame(0, SimOrder::count());
        $this->assertEquals(100, $this->customer->fresh()->balance);
        $this->assertSame(0, BalanceTransaction::count());
    }

    public function test_balance_limit_allows_ordering_into_negative_balance(): void
    {
        $this->customer->forceFill(['balance' => 100, 'balance_limit' => 200])->save();

        $this->service->placeOrder($this->customer, $this->package(270)->id, '05321234567');

        $this->assertEquals(-170, $this->customer->fresh()->balance);
    }

    public function test_inactive_package_cannot_be_ordered(): void
    {
        $package = $this->package(270);
        $package->update(['is_active' => false]);

        $this->expectException(SimOrderException::class);
        $this->service->placeOrder($this->customer, $package->id, '05321234567');
    }

    public function test_reject_refunds_exactly_once(): void
    {
        $order = $this->service->placeOrder($this->customer, $this->package(550)->id, '05321234567');
        $this->assertEquals(450, $this->customer->fresh()->balance);

        $this->service->reject($order, $this->admin, 'Wrong number');

        $order->refresh();
        $this->assertSame(SimOrder::STATUS_REJECTED, $order->status);
        $this->assertSame('Wrong number', $order->admin_notes);
        $this->assertSame($this->admin->id, $order->processed_by);
        $this->assertEquals(1000, $this->customer->fresh()->balance);
        Notification::assertSentTo($this->customer, SimOrderStatusNotification::class);

        // A second reject (double click / two admins) must not refund again
        try {
            $this->service->reject($order, $this->admin, 'again');
            $this->fail('Expected SimOrderException');
        } catch (SimOrderException) {
        }

        $this->assertEquals(1000, $this->customer->fresh()->balance);
        $this->assertSame(1, BalanceTransaction::where('type', 'deposit')->count());
    }

    public function test_activated_order_can_be_cancelled_and_refunded_once(): void
    {
        $order = $this->service->placeOrder($this->customer, $this->package(270)->id, '05321234567');
        $this->assertSame(SimOrder::STATUS_COMPLETED, $order->fresh()->status);

        // Already activated: confirming again is refused
        try {
            $this->service->complete($order, $this->admin);
            $this->fail('Expected SimOrderException');
        } catch (SimOrderException) {
        }

        // Loading failed on the supplier panel → cancel & refund
        $this->service->reject($order, $this->admin, 'Line not eligible');
        $this->assertSame(SimOrder::STATUS_REJECTED, $order->fresh()->status);
        $this->assertEquals(1000, $this->customer->fresh()->balance);

        $this->expectException(SimOrderException::class);
        $this->service->reject($order, $this->admin, 'again');
    }

    public function test_legacy_pending_order_can_still_be_confirmed(): void
    {
        $order = $this->service->placeOrder($this->customer, $this->package(270)->id, '05321234567');
        $order->update(['status' => SimOrder::STATUS_PENDING, 'processed_at' => null]); // placed before instant activation

        $this->service->complete($order, $this->admin, 'done');

        $this->assertSame(SimOrder::STATUS_COMPLETED, $order->fresh()->status);
        $this->assertSame($this->admin->id, $order->fresh()->processed_by);
        Notification::assertSentTo($this->customer, SimOrderStatusNotification::class);
    }

    public function test_super_admin_orders_are_not_charged(): void
    {
        $this->admin->update(['balance' => 0]);

        $order = $this->service->placeOrder($this->admin, $this->package(1000)->id, '5051234567');
        $this->assertEquals(0, $order->charged_amount);
        $this->assertEquals(0, $this->admin->fresh()->balance);

        $this->service->reject($order, $this->admin, 'test');
        $this->assertEquals(0, $this->admin->fresh()->balance);
        $this->assertSame(0, BalanceTransaction::count());
    }

    public function test_order_keeps_price_and_name_snapshot_after_package_edit(): void
    {
        $package = $this->package(900);
        $order = $this->service->placeOrder($this->customer, $package->id, '05321234567');

        $package->update(['price' => 950, 'name_ar' => 'اسم جديد', 'network_name' => 'Other']);

        $order->refresh();
        $this->assertEquals(900, $order->price);
        $this->assertSame('Türk Telekom', $order->network_name); // what it was bought as, not the edited 'Other'
        $this->assertSame('باقة ترك تلكوم 50 جيجا - شهر (فيزيائية)', $order->package_name_ar);
    }

    public function test_customer_can_order_through_the_buy_screen(): void
    {
        $package = $this->package(350);

        Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->assertSee($package->name_ar)
            ->call('selectPackage', $package->id)
            ->assertSee(__('messages.sim_phone_label_physical'))
            ->assertSeeHtml('placeholder="' . __('messages.sim_phone_last8_placeholder') . '"')
            ->assertSet('phoneNumber', '')
            ->set('phoneNumber', '5123 4567') // only the last 8 digits; "50" is fixed
            ->set('customerName', 'Ali')
            ->call('placeOrder')
            ->assertHasNoErrors()
            ->assertSet('selectedPackageId', null)
            ->assertSet('phoneNumber', '')
            ->assertDispatched('request-created')
            ->assertDispatched('sim-order-created');

        $order = SimOrder::sole();
        $this->assertSame('5051234567', $order->phone_number);
        $this->assertSame('Ali', $order->customer_name);

        // A pasted full number is accepted as well
        Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->call('selectPackage', $this->package(270)->id)
            ->set('phoneNumber', '+90 505 987 65 43')
            ->call('placeOrder')
            ->assertHasNoErrors();
        $this->assertSame('5059876543', SimOrder::latest('id')->first()->phone_number);
        $this->assertEquals(380, $this->customer->fresh()->balance); // 1000 - 350 - 270
    }

    public function test_the_same_order_sent_twice_is_charged_and_loaded_once(): void
    {
        $this->customer->update(['balance' => 5000]);
        $package = $this->package(270);
        $first = $this->service->placeOrder($this->customer, $package->id, '5051234567');

        // Sent again (double tap, or again after a slow answer): refused, nothing charged, the first order named
        try {
            $this->service->placeOrder($this->customer, $package->id, '5051234567');
            $this->fail('Expected a duplicate_order refusal');
        } catch (SimOrderException $e) {
            $this->assertSame('duplicate_order', $e->errorCode);
            $this->assertSame($first->id, $e->orderId);
            $this->assertStringContainsString($first->order_number, $e->getMessage());
        }
        $this->assertSame(1, SimOrder::count());
        $this->assertEquals(4730, $this->customer->fresh()->balance);
        $this->assertSame(1, BalanceTransaction::where('user_id', $this->customer->id)->count());

        // Another number, or another package: a new order as usual
        $this->service->placeOrder($this->customer, $package->id, '5059999999');
        $this->service->placeOrder($this->customer, $this->package(350)->id, '5051234567');

        // On purpose: once, as a repeat of that very order
        $again = $this->service->placeOrder($this->customer, $package->id, '5051234567', repeatOf: $first->id);
        $this->assertNotSame($first->id, $again->id);
        $this->expectException(SimOrderException::class);
        $this->service->placeOrder($this->customer, $package->id, '5051234567', repeatOf: $first->id);
    }

    public function test_a_refunded_or_older_order_does_not_block_the_same_order(): void
    {
        $package = $this->package(270);
        $first = $this->service->placeOrder($this->customer, $package->id, '5051234567');
        $this->service->reject($first, $this->admin, 'Wrong number');

        // The first one was refunded: ordering it again is a new order
        $second = $this->service->placeOrder($this->customer, $package->id, '5051234567');

        // After the 10 minutes: a new order too
        $this->travel(SimOrderService::DUPLICATE_MINUTES + 1)->minutes();
        $this->service->placeOrder($this->customer, $package->id, '5051234567');
        $this->assertSame(3, SimOrder::count());
        $this->assertEquals(1000 - 270 - 270, $this->customer->fresh()->balance);

        // Our other customers are not affected by this one's orders
        $other = User::factory()->create(['balance' => 500]);
        $other->assignRole('Customer');
        $this->service->placeOrder($other, $package->id, '5051234567');
        $this->assertNotNull($second->fresh());
    }

    public function test_the_buy_screen_says_the_order_was_already_sent_and_can_repeat_it_once(): void
    {
        $package = $this->package(270);
        $screen = Livewire::actingAs($this->customer)->test(BuyPackage::class);
        $order = fn() => $screen->call('selectPackage', $package->id)->set('phoneNumber', '51234567')->call('placeOrder');

        $order()->assertHasNoErrors();
        $first = SimOrder::sole();

        // Sent again: told, with the first order's number, and not charged
        $order()->assertHasErrors('order')
            ->assertSee($first->order_number)
            ->assertSee(__('messages.sim_duplicate_order_again'))
            ->assertSet('repeatOf', $first->id);
        $this->assertSame(1, SimOrder::count());
        $this->assertEquals(730, $this->customer->fresh()->balance);

        // «طلب آخر لنفس الرقم عن قصد»: one more order, and a second tap on it makes no third one
        $screen->call('placeOrder', true)->assertHasNoErrors()->assertSet('repeatOf', null);
        $this->assertSame(2, SimOrder::count());
        $this->assertEquals(460, $this->customer->fresh()->balance);

        // Sent once more: told again, now about the newest one
        $order()->assertHasErrors('order')->assertSet('repeatOf', SimOrder::latest('id')->value('id'));
        $this->assertSame(2, SimOrder::count());
    }

    public function test_order_opens_a_confirmation_window_with_its_details(): void
    {
        $package = $this->package(350);

        $component = Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->call('selectPackage', $package->id)
            ->set('phoneNumber', '51234567')
            ->call('placeOrder')
            ->assertHasNoErrors();

        $order = SimOrder::sole();
        $component->assertSet('lastOrderId', $order->id)
            ->assertSee(__('messages.sim_receipt_title_sent'))
            ->assertSee(__('messages.sim_receipt_desc_queued')) // no supplier connected here → the team loads it
            ->assertSee(__('messages.sim_status_completed'))
            ->assertDontSee(__('messages.sim_receipt_title_loaded'))
            ->assertSee($order->order_number)
            ->assertSee('5051234567')
            ->assertSee($package->name_ar)
            ->assertSee(__('messages.sim_receipt_charged'))
            ->assertSee(__('messages.sim_receipt_balance'))
            ->assertSee('650 ₺')                                   // 1000 - 350
            ->assertDontSee(__('messages.sim_receipt_supplier'));  // shops never see suppliers
    }

    public function test_confirmation_window_follows_the_order_status(): void
    {
        $component = Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->call('selectPackage', $this->package(350)->id)
            ->set('phoneNumber', '51234567')
            ->call('placeOrder');
        $order = SimOrder::sole();

        // Sent to a supplier: loading, and the window keeps re-reading the order
        $order->update(['api_status' => SimOrder::API_PROCESSING, 'api_supplier' => 'telekomtl']);
        $component->call('$refresh')
            ->assertSee(__('messages.sim_receipt_desc_loading'))
            ->assertSee(__('messages.sim_status_loading'))
            ->assertSee(__('messages.sim_receipt_live_hint'))
            ->assertDontSee('telekomtl'); // shops never see suppliers

        // The supplier confirmed (cron / «تحقق الآن»)
        $order->update(['api_status' => SimOrder::API_SUCCESS]);
        $component->call('$refresh')
            ->assertSee(__('messages.sim_receipt_title_loaded'))
            ->assertSee(__('messages.sim_status_loaded'))
            ->assertDontSee(__('messages.sim_receipt_live_hint')); // settled: no more polling

        // A refused order says the money came back
        $component->call('closeReceipt')
            ->assertSet('lastOrderId', null)
            ->call('selectPackage', $this->package(270)->id)
            ->set('phoneNumber', '51234568')
            ->call('placeOrder');
        $second = SimOrder::latest('id')->first();
        $this->service->reject($second, $this->admin, 'رقم غير صحيح');
        $component->call('$refresh')
            ->assertSet('lastOrderId', $second->id)
            ->assertSee(__('messages.sim_receipt_title_failed'))
            ->assertSee(__('messages.sim_receipt_desc_failed', ['amount' => '270']))
            ->assertSee(__('messages.sim_receipt_refunded'));
    }

    public function test_confirmation_window_closes_or_opens_the_order_history(): void
    {
        $component = Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->call('selectPackage', $this->package(350)->id)
            ->set('phoneNumber', '51234567')
            ->call('placeOrder');

        $component->call('showOrders')
            ->assertDispatched('sim-show-orders')
            ->assertSet('lastOrderId', null)
            ->assertDontSee(__('messages.sim_receipt_title_received'));
    }

    public function test_confirmation_window_never_shows_someone_elses_order(): void
    {
        $other = $this->service->placeOrder($this->admin, $this->package(350)->id, '5059999999');

        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->set('lastOrderId', $other->id);
    }

    public function test_buy_screen_validates_phone_and_shows_balance_error(): void
    {
        $component = Livewire::actingAs($this->customer)->test(BuyPackage::class);

        $component->set('phoneNumber', '')->call('placeOrder')->assertHasErrors(['selectedPackageId', 'phoneNumber']);

        // Physical SIM: exactly the 8 digits after the fixed "50"
        $component->call('selectPackage', $this->package(270)->id);
        foreach (['50', '1234567', '123456789', 'abcdefgh', '5351234567', '505123456789'] as $bad) {
            $component->set('phoneNumber', $bad)->call('placeOrder')
                ->assertSee(__('messages.sim_invalid_last8'));
        }
        foreach (['51234567', '5123 4567', '5051234567', '0505 123 45 67', '+90 505 123 45 67'] as $good) {
            $this->assertSame('51234567', BuyPackage::lastEightDigits($good), $good);
        }

        // eSIM: the link is texted to a Turkish mobile (the supplier's GSM NO), so foreign numbers are refused
        $esim = SimPackage::where('supplier_code', 'E-SİM Turkiye_5gb_30gun')->firstOrFail();
        $component->call('selectPackage', $esim->id);
        foreach (['+49 151 12345678', '0212 123 45 67', '555123456', 'abc'] as $bad) {
            $component->set('phoneNumber', $bad)->call('placeOrder')
                ->assertSee(__('messages.sim_invalid_phone_esim'));
        }
        $component->set('phoneNumber', '+90 555 123 45 67')
            ->call('placeOrder')
            ->assertHasNoErrors();
        $this->assertSame('5551234567', SimOrder::sole()->phone_number);
        SimOrder::query()->forceDelete();

        $this->customer->update(['balance' => 0]);
        $component->call('selectPackage', $this->package(1000)->id)
            ->set('phoneNumber', '51234567')
            ->call('placeOrder')
            ->assertHasErrors('order');

        $this->assertSame(0, SimOrder::count());
    }

    public function test_europe_tab_lists_europe_packages(): void
    {
        Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->assertDontSee('باقة أوروبا 20 جيجا')
            ->assertSeeHtml('<span dir="ltr">Türk Telekom</span>')
            ->call('selectRegion', 'europe')
            ->assertSeeHtml('<span dir="ltr">eSIM</span>')
            ->assertDontSeeHtml('<span dir="ltr">Türk Telekom</span>')
            ->assertSee('باقة أوروبا 20 جيجا - 30 يوم (فيزيائية)')
            ->assertDontSee('باقة ترك تلكوم 5 جيجا');
    }

    public function test_customer_sees_only_own_orders_and_cannot_process_them(): void
    {
        $other = User::factory()->create(['balance' => 1000]);
        $other->assignRole('Customer');

        $mine = $this->service->placeOrder($this->customer, $this->package(270)->id, '05320000001');
        $this->service->placeOrder($other, $this->package(270)->id, '05320000002');

        Livewire::actingAs($this->customer)
            ->test(Orders::class)
            ->assertSee('05320000001')
            ->assertDontSee('05320000002')
            ->assertSee(__('messages.sim_status_completed'))
            ->assertDontSee(__('messages.sim_cancel_refund'))
            ->call('reject', $mine->id, 'mine')
            ->assertForbidden();

        $this->assertSame(SimOrder::STATUS_COMPLETED, $mine->fresh()->status);
        $this->assertEquals(730, $this->customer->fresh()->balance);
    }

    public function test_manager_can_cancel_activated_orders_from_orders_screen(): void
    {
        $a = $this->service->placeOrder($this->customer, $this->package(270)->id, '05320000001');
        $b = $this->service->placeOrder($this->customer, $this->package(350)->id, '05320000002');

        Livewire::actingAs($this->admin)
            ->test(Orders::class)
            ->assertSet('statusFilter', 'all')
            ->assertSee('05320000001')
            ->assertSee('Turkiye_5gb_30gun') // supplier code visible to managers
            ->assertSee(__('messages.sim_cancel_refund'))
            ->assertDontSeeHtml('$wire.complete(') // nothing left to confirm
            ->call('reject', $b->id, '')        // reason is required
            ->assertSee(__('messages.sim_reject_reason_required'))
            ->call('reject', $b->id, 'Number not eligible')
            ->set('statusFilter', 'completed')
            ->assertSee('05320000001')
            ->assertDontSee('05320000002');

        $this->assertSame(SimOrder::STATUS_COMPLETED, $a->fresh()->status);
        $this->assertSame(SimOrder::STATUS_REJECTED, $b->fresh()->status);
        $this->assertEquals(730, $this->customer->fresh()->balance); // 1000 - 270 (350 refunded)
    }

    public function test_packages_manager_is_admin_only_and_autofills_names(): void
    {
        Livewire::actingAs($this->customer)->test(PackagesManager::class)->assertForbidden();

        Livewire::actingAs($this->admin)
            ->test(PackagesManager::class)
            ->call('create')
            ->set('region', 'europe')
            ->set('simType', 'esim')
            ->set('dataGb', 50)
            ->set('validityDays', 30)
            ->set('price', 2500)
            ->set('networkName', '  eSIM ')
            ->call('save')
            ->assertHasNoErrors();

        $created = SimPackage::where('price', 2500)->sole();
        $this->assertSame('باقة أوروبا 50 جيجا - 30 يوم (eSIM)', $created->name_ar);
        $this->assertSame('Avrupa 50 GB - 30 Gün (E-SIM)', $created->name_tr);
        $this->assertSame('eSIM', $created->network_name);

        Livewire::actingAs($this->admin)
            ->test(PackagesManager::class)
            ->call('edit', $created->id)
            ->set('price', '')
            ->call('save')
            ->assertHasErrors(['price' => 'required']);
    }

    public function test_check_balance_links_point_to_our_public_page(): void
    {
        $publicUrl = route('sims.balance');
        $this->assertStringEndsWith('/ar/sim-balance', $publicUrl);
        $link = 'href="' . $publicUrl . '" target="_blank"';

        // Customers & agents: on the buy screen, plus a "copy link for your customers" button
        Livewire::actingAs($this->customer)
            ->test(BuyPackage::class)
            ->assertSee(__('messages.sim_check_balance'))
            ->assertSee(__('messages.sim_check_balance_desc'))
            ->assertSeeHtml($link)
            ->assertSee(__('messages.sim_share_link'))
            ->assertSeeHtml("writeText('" . str_replace('/', '\/', $publicUrl) . "')");

        // Team: in the admin sidebar, from any tab
        Livewire::withQueryParams(['activeTab' => 'sim_orders'])
            ->actingAs($this->admin)
            ->test(\App\Livewire\Admin\AdminDashboard::class)
            ->assertSeeHtml($link);
    }

    public function test_public_balance_page_works_without_login(): void
    {
        // Guest (not logged in) in Arabic: our own form; the supplier is never named or loaded (2026-12-07)
        $this->get(route('sims.balance'))
            ->assertOk()
            ->assertSee(__('messages.sim_public_title', [], 'ar'))
            ->assertSee(__('messages.sim_public_step1', [], 'ar'))
            ->assertSee(__('messages.sim_public_check_button', [], 'ar'))
            ->assertDontSee('esimqrcode')
            ->assertDontSee('<iframe', false)
            ->assertSee('https://wa.me/+306945232316?text=' . rawurlencode(__('messages.sim_public_whatsapp_text', [], 'ar')), false)
            ->assertSee('href="' . route('login') . '"', false)
            ->assertDontSee('270 ₺');                                                          // wholesale prices stay private
    }

    /** «كيف المبرمج استطاع كشفها… هل من network؟»: our server asks; the visitor only talks to us and sees four values */
    public function test_the_balance_is_asked_by_our_server_and_only_four_values_come_back(): void
    {
        config(['services.sim.balance_api_url' => 'https://supplier.test/api/esim/query']);
        Http::fake([
            'supplier.test/api/esim/query?lookup=8912345' => Http::response([
                'status' => 'OK',
                'usage' => [
                    'packageName' => 'Tele CARD 20GB',
                    'totalDataMB' => 20480,
                    'remainingDataMB' => 5120,
                    'daysRemaining' => 12,
                    'panel' => 'secret-panel.example',
                    'iccid' => '8990011122233344',
                ]
            ]),
            'supplier.test/api/esim/query?lookup=0000000' => Http::response(['error' => 'Siparis bulunamadi'], 404),
            'supplier.test/*' => Http::response('oops', 500),
        ]);

        $page = Livewire::test(SimBalance::class)->set('code', ' 891 2345 ')->call('check')
            ->assertSet('error', '')
            ->assertSee('Tele CARD 20GB')
            ->assertSee('5 GB')
            ->assertSee(__('messages.sim_public_result_of', ['total' => '20 GB']))
            ->assertSee(__('messages.sim_public_days_value', ['count' => 12]))
            ->assertDontSee('supplier.test')->assertDontSee('secret-panel')->assertDontSee('8990011122233344');
        $this->assertSame(['package', 'total_mb', 'remaining_mb', 'days'], array_keys($page->get('result')));
        $this->assertStringNotContainsString('supplier.test', json_encode($page->snapshot));
        Http::assertSent(fn(Request $r) => $r->url() === 'https://supplier.test/api/esim/query?lookup=8912345');

        // The supplier's own wording never reaches the page
        Livewire::test(SimBalance::class)->set('code', '0000000')->call('check')
            ->assertSee(__('messages.sim_public_not_found'))->assertDontSee('Siparis');
        Livewire::test(SimBalance::class)->set('code', '1111111')->call('check')->assertSee(__('messages.sim_public_unavailable'));
        Livewire::test(SimBalance::class)->set('code', 'a<b>')->call('check')->assertSee(__('messages.sim_public_code_invalid'));
        Http::assertSentCount(3);
    }

    public function test_one_connection_checks_a_few_codes_a_minute(): void
    {
        RateLimiter::clear('sim-balance:127.0.0.1');
        Http::fake(['*' => Http::response(['error' => 'Siparis bulunamadi'], 404)]);

        $page = Livewire::test(SimBalance::class)->set('code', '1234567');
        for ($i = 0; $i < SimBalanceLookupService::PER_MINUTE; $i++) {
            $page->call('check')->assertSee(__('messages.sim_public_not_found'));
        }
        $page->call('check')->assertSee(__('messages.sim_public_too_many'));
        Http::assertSentCount(SimBalanceLookupService::PER_MINUTE);
    }

    public function test_data_is_shown_in_gb_or_mb(): void
    {
        $this->assertSame('20 GB', SimBalanceLookupService::formatData(20480));
        $this->assertSame('1.5 GB', SimBalanceLookupService::formatData(1536));
        $this->assertSame('512 MB', SimBalanceLookupService::formatData(512));
        $this->assertSame('0 MB', SimBalanceLookupService::formatData(0));
    }

    public function test_login_and_rates_pages_link_to_the_public_balance_page(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('href="' . route('sims.balance') . '"', false)
            ->assertSee(__('messages.sim_public_login_link', [], 'ar'));

        $this->get(route('rates.public'))
            ->assertOk()
            ->assertSee('href="' . route('sims.balance') . '"', false);
    }

    public function test_price_formatting(): void
    {
        $this->assertSame('1,100', SimPackage::formatPrice(1100));
        $this->assertSame('299.50', SimPackage::formatPrice('299.5'));
    }
    public function test_new_order_is_posted_once_to_the_tele_card_whatsapp_group(): void
    {
        $this->customer->forceFill(['name' => 'Shop One'])->save();
        $secondManager = User::factory()->create();
        $secondManager->assignRole('Super Admin');

        app()->setLocale('tr'); // the group message is always Arabic
        $order = $this->service->placeOrder($this->customer, $this->package(350)->id, '5051234567', 'Ali', 'urgent');

        Http::assertSentCount(1); // one group message, not one per admin
        Http::assertSent(function (Request $request) use ($order) {
            $message = $request['message'];

            return $request->url() === 'https://provider.wakeel.cc/api/v1/message/send'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['phone'] === '120363431257235608@g.us'
                && $message === implode("\n", [
                    '📶 *طلب باقة جديد - Türk Telekom*',
                    '',
                    '👤 *Shop One*',
                    '```5051234567```',             // full number with 50 in one copy block
                    '💰 قيمة الرصيد: *350 ₺*',
                    '📦 تركيا 10 جيجا - 30 يوم',
                    '🙋 الزبون: Ali',
                    '📝 ملاحظات: urgent',
                ])
                && !str_contains($message, $order->order_number); // short format
        });

        // Admins still get the in-app (bell) notification, but nothing goes to Telegram
        Notification::assertSentTo(
            [$this->admin, $secondManager],
            NewSimOrderNotification::class,
            fn($notification, $channels) => $channels === ['database']
        );
    }

    public function test_group_message_short_package_names_and_copy_value(): void
    {
        $notifier = app(\App\Services\WhatsApp\SimOrderGroupNotifier::class);
        $this->customer->update(['balance' => 5000]);

        $sixMonths = $this->service->placeOrder($this->customer, $this->package(1100)->id, '5059876543');
        $this->assertStringContainsString("```5059876543```\n💰 قيمة الرصيد: *1,100 ₺*\n📦 تركيا 50 جيجا - 6 أشهر", $notifier->newOrderMessage($sixMonths));

        $europe = $this->service->placeOrder($this->customer, $this->package(500)->id, '5051112233');
        $this->assertStringContainsString('📦 أوروبا 5 جيجا - 30 يوم', $notifier->newOrderMessage($europe));
        $this->assertStringContainsString('طلب باقة جديد - eSIM', $notifier->newOrderMessage($europe));

        // The admin "copy" button copies the same full number
        Livewire::actingAs($this->admin)
            ->test(Orders::class)
            ->assertSee('5059876543')
            ->assertSeeHtml("writeText('5059876543')")
            ->assertDontSeeHtml("writeText('59876543')");
    }

    public function test_group_message_problems_never_block_the_order(): void
    {
        // Wakeel down
        Http::fake(['provider.wakeel.cc/*' => Http::response('error', 500)]);
        $this->service->placeOrder($this->customer, $this->package(270)->id, '5051234567');

        // Wakeel not configured: no request at all
        config(['whatsapp.providers.wakeel.api_key' => null]);
        $this->service->placeOrder($this->customer, $this->package(270)->id, '5051234568');

        $this->assertSame(2, SimOrder::count());
        $this->assertEquals(460, $this->customer->fresh()->balance);
        Http::assertSentCount(1);
    }

    public function test_status_notifications_go_to_whatsapp_not_telegram(): void
    {
        $this->customer->forceFill(['phone' => '+905320000000', 'telegram_chat_id' => '111'])->save();
        $order = $this->service->placeOrder($this->customer, $this->package(350)->id, '5051234567');

        $this->service->reject($order, $this->admin, 'Bad number');
        $status = new SimOrderStatusNotification($order->fresh(), SimOrder::STATUS_REJECTED);

        $this->assertSame(['database', WhatsAppChannel::class], $status->via($this->customer));
        $this->assertNotContains(TelegramChannel::class, (new NewSimOrderNotification($order))->via($this->admin));
        $this->assertStringContainsString('350 ₺', $status->toArray($this->customer)['message']);
        $whatsApp = $status->toWhatsApp($this->customer);
        $this->assertSame('+905320000000', $whatsApp['to']);
        $this->assertStringContainsString('Bad number', $whatsApp['message']);

        app()->setLocale('tr');
        $this->assertSame('Paket Talebi Reddedildi', $status->toArray($this->customer)['title']);
        $completed = new SimOrderStatusNotification($order->fresh(), SimOrder::STATUS_COMPLETED);
        $this->assertSame('Paket Aktif Edildi', $completed->toArray($this->customer)['title']);
        $this->assertStringContainsString('Türk Telekom 10 GB - 30 Gün (Fiziksel)', $completed->toArray($this->customer)['message']);
    }

    public function test_admin_dashboard_renders_sim_tabs_with_pending_badge(): void
    {
        $this->service->placeOrder($this->customer, $this->package(270)->id, '05320000001');

        foreach (['sim_orders', 'sim_buy', 'sim_packages'] as $tab) {
            Livewire::withQueryParams(['activeTab' => $tab])
                ->actingAs($this->admin)
                ->test(\App\Livewire\Admin\AdminDashboard::class)
                ->assertOk()
                ->assertSee(__('messages.sim_manage_packages'))
                ->assertSeeHtml('sim.' . str_replace('_', '-', ['sim_orders' => 'orders', 'sim_buy' => 'buy-package', 'sim_packages' => 'packages-manager'][$tab]));
        }

        // Agents can buy but don't get the management entry
        $agent = User::factory()->create(['balance' => 500]);
        $agent->assignRole('Agent');
        Livewire::withQueryParams(['activeTab' => 'sim_buy'])
            ->actingAs($agent)
            ->test(\App\Livewire\Admin\AdminDashboard::class)
            ->assertSee(__('messages.sim_buy_package'))
            ->assertDontSee(__('messages.sim_manage_packages'));
    }

    public function test_customer_sims_page_and_apps_card_render(): void
    {
        $response = $this->actingAs($this->customer)->get(route('sims.dashboard'));
        $response->assertOk()
            ->assertSee(__('messages.sim_packages_system'))
            ->assertSee(__('messages.sim_buy_package'))
            ->assertSee(__('messages.sim_my_orders'));

        $this->actingAs($this->customer)->get(route('apps'))
            ->assertOk()
            ->assertSee(route('sims.dashboard'), false);

        $this->actingAs($this->admin)->get(route('sims.dashboard'))
            ->assertRedirectContains('activeTab=sim_orders');
    }
}
