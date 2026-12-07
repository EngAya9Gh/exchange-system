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
use App\Livewire\Customer\CustomerPayments;
use App\Livewire\Sim\BuyPackage;
use App\Livewire\Sim\Orders;

/**
 * «طلع إنتو رابطين مع هدول… لازم يكون مشفّر» (owner, 2026-12-07): our suppliers are our business. Nothing that a customer,
 * an agency owner, an agency's user, an API partner or a visitor receives (pages, Livewire data, API answers) names a
 * supplier, its panel, its product codes or what an order cost us — even when every supplier field is filled in.
 */
class SupplierNamesStayInternalTest extends TestCase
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

    private const NEEDLES = ['kontor', 'telekomtl', 'merkez', 'onlinekart', 'znet', '/servis', 'bayi.', 'esimqrcode', 'web.app', 'bayiwebpanel', 'paystore', 'supplier_code', 'api_code', 'api_operator', 'api_tip', 'telekomtl_', 'api_supplier', 'api_message', 'api_note', 'api_cost', 'api_unique_id', 'TURKTELEKOM', 'HIZLI FİZİKSEL', 'Fiyat Ayar', 'GetDeposit', 'tahsilat', 'paystore', 'fatura-test'];

    private array $found = [];

    private array $seen = [];

    private function scan(string $where, string $body): void
    {
        $this->seen[] = $where;
        foreach (self::NEEDLES as $needle) {
            $pos = 0;
            while (($pos = mb_stripos($body, $needle, $pos)) !== false) {
                $this->found[] = sprintf('%-45s %-14s …%s…', $where, $needle, str_replace(["\n", "\r"], ' ', mb_substr($body, max(0, $pos - 90), 200)));
                $pos += mb_strlen($needle);
            }
        }
    }

    public function test_no_supplier_trace_reaches_customers_agencies_visitors_or_partners(): void
    {
        $member = $this->member(['balance' => 900]);
        $pkg = SimPackage::where('price', 270)->where('sim_type', 'physical')->where('is_fast', false)->firstOrFail();
        $pkg->forceFill(['supplier_code' => 'TT-5', 'api_operator' => 'TeleCard', 'api_tip' => 'TeleCard', 'api_code' => '26240', 'telekomtl_operator' => 'TURKTELEKOM', 'telekomtl_tip' => 'eSIM', 'telekomtl_code' => '115'])->save();

        foreach ([$this->owner, $member, $this->outsider] as $i => $u) {
            SimOrder::create([
                'user_id' => $u->id, 'sim_package_id' => $pkg->id, 'package_name_ar' => $pkg->name_ar, 'package_name_tr' => $pkg->name_tr,
                'region' => $pkg->region, 'sim_type' => $pkg->sim_type, 'network_name' => $pkg->network_name, 'price' => 270, 'charged_amount' => 270,
                'phone_number' => '505123456' . $i, 'status' => $i === 1 ? 'rejected' : 'completed', 'agency_id' => $u->agency_id,
                'admin_notes' => $i === 1 ? 'لم تُحمَّل الباقة' : null, 'api_status' => $i === 1 ? 'failed' : 'success', 'api_supplier' => 'telekomtl',
                'api_message' => 'kontor86 Bakiye yetersiz', 'api_note' => json_encode(['kontor86' => 'Ürün kapalı']), 'api_cost' => 200, 'api_unique_id' => 'ZN-1', 'client_reference' => 'REF-' . $i,
            ]);
        }

        $member->forceFill(['api_enabled' => true])->save();
        $key = $member->issueApiToken();

        // Visitors
        foreach (['/ar/rates', '/ar/sim-balance', '/ar/api-docs', '/ar/egp', '/login', '/login?a=mohammed', '/register', '/ar/fatura-test-balance'] as $url) {
            $r = $this->get($url);
            $this->scan("guest GET $url [{$r->status()}]", (string) $r->getContent());
        }
        auth()->logout();

        // Signed-in customers, the agency owner and his user: full pages
        foreach (['owner' => $this->owner, 'member' => $member, 'customer' => $this->outsider] as $who => $u) {
            foreach (['/ar/apps', '/ar/sims', '/ar/dashboard', '/ar/invoices', '/ar/profile', '/ar/my-payments', '/ar/my-users', '/ar/my-users?tab=deposits', '/ar/my-users?tab=prices', '/ar/my-users?tab=orders', '/ar/my-users?tab=settings'] as $url) {
                $r = $this->actingAs($u)->get($url);
                $this->scan("$who GET $url [{$r->status()}]", (string) $r->getContent());
            }
            // Livewire components after interactions (the snapshot carries every public property)
            foreach (SimPackage::TABS as $tab) {
                $c = Livewire::actingAs($u)->test(BuyPackage::class)->call('selectRegion', $tab);
                $this->scan("$who BuyPackage tab=$tab", $c->html(false) . json_encode($c->snapshot));
            }
            $c = Livewire::actingAs($u)->test(BuyPackage::class)->call('selectPackage', $pkg->id);
            $this->scan("$who BuyPackage selected", $c->html(false) . json_encode($c->snapshot));
            $c = Livewire::actingAs($u)->test(Orders::class);
            $this->scan("$who Orders", $c->html(false) . json_encode($c->snapshot));
            $c = Livewire::actingAs($u)->test(DepositFunds::class);
            $this->scan("$who DepositFunds", $c->html(false) . json_encode($c->snapshot));
            $c = Livewire::actingAs($u)->test(CustomerPayments::class);
            $this->scan("$who CustomerPayments", $c->html(false) . json_encode($c->snapshot));
        }
        foreach (['users', 'deposits', 'orders', 'settings', 'prices'] as $tab) {
            try {
                $c = Livewire::actingAs($this->owner)->test(MyUsers::class)->call('setTab', $tab);
                $this->scan("owner MyUsers tab=$tab", $c->html(false) . json_encode($c->snapshot));
            } catch (\Throwable $e) { $this->found[] = "owner MyUsers tab=$tab ERROR " . $e->getMessage(); }
        }
        try {
            $c = Livewire::actingAs($this->owner)->test(MyUsers::class)->call('showOrders', $member->id);
            $this->scan('owner MyUsers showOrders', $c->html(false) . json_encode($c->snapshot));
        } catch (\Throwable $e) { $this->found[] = 'owner MyUsers showOrders ERROR ' . $e->getMessage(); }
        try {
            $c = Livewire::actingAs($this->owner)->test(PriceList::class, ['agencyId' => $this->agency->id]);
            $this->scan('owner PriceList', $c->html(false) . json_encode($c->snapshot));
        } catch (\Throwable $e) { $this->found[] = 'owner PriceList ERROR ' . $e->getMessage(); }

        // Partner API
        auth()->logout();
        foreach ([['GET', '/api/v1/balance'], ['GET', '/api/v1/packages'], ['GET', '/api/v1/orders/REF-1'], ['POST', '/api/v1/orders']] as [$m, $u]) {
            $r = $this->json($m, $u, $m === 'POST' ? ['package_id' => $pkg->id, 'phone' => '5059998877', 'reference' => 'NEW-1'] : [], ['Authorization' => 'Bearer ' . $key]);
            $this->scan("api $m $u [{$r->status()}]", (string) $r->getContent());
        }

        $this->assertGreaterThan(80, count($this->seen)); // every page above was really opened
        $this->assertSame([], $this->found, "A supplier trace reaches someone outside our team:\n" . implode("\n", $this->found));
    }

    /** What a browser loads or links to (its Network tab): fonts, display libraries and our WhatsApp/Telegram links only */
    private const ALLOWED_HOSTS = ['localhost', 'www.w3.org', 'fonts.googleapis.com', 'fonts.gstatic.com', 'fonts.bunny.net', 'cdn.jsdelivr.net', 'cdnjs.cloudflare.com', 'wa.me', 't.me', 'api.qrserver.com'];

    public function test_the_browser_of_customers_agencies_and_visitors_loads_nothing_from_a_supplier(): void
    {
        $member = $this->member(['balance' => 100]);
        \Illuminate\Support\Facades\DB::table('transfers')->insert(['transfer_number' => 'TR-9', 'user_id' => $this->outsider->id, 'sender_name' => 'A', 'sender_phone' => '1', 'recipient_name' => 'B', 'recipient_phone' => '2', 'amount' => 100, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\DB::table('bill_payments')->insert(['user_id' => $this->outsider->id, 'kurum_id' => 1, 'abone_no' => '123', 'amount' => 50, 'tahsilat_api_islem_id' => 'BILL_1', 'created_at' => now(), 'updated_at' => now()]);

        $pages = [];
        foreach (['/login', '/login?a=mohammed', '/register', '/ar/rates', '/ar/egp', '/ar/sim-balance', '/ar/sim-balance?a=mohammed', '/ar/api-docs', '/receipts/TR-9', '/transfers/verify/TR-9', '/bill-receipts/BILL_1'] as $url) {
            $pages["guest $url"] = $this->get($url);
        }
        foreach (['customer' => $this->outsider, 'agency-owner' => $this->owner, 'agency-user' => $member] as $who => $user) {
            foreach (['/ar/apps', '/ar/sims', '/ar/dashboard', '/ar/invoices', '/ar/profile', '/ar/my-payments', '/ar/my-users', '/ar/my-users?tab=settings', '/ar/my-users?tab=prices'] as $url) {
                $pages["$who $url"] = $this->actingAs($user)->get($url);
            }
        }

        $outside = [];
        foreach ($pages as $where => $response) {
            preg_match_all('#(?:src|href|action|data-src|url|fetch)\s*[=(]\s*["\']?(?:https?:)?//([A-Za-z0-9.-]+\.[A-Za-z]{2,})#i', (string) $response->getContent(), $m);
            foreach (array_unique(array_map('strtolower', $m[1])) as $host) {
                if (!in_array($host, self::ALLOWED_HOSTS, true)) {
                    $outside[] = "$where → $host";
                }
            }
        }

        $this->assertGreaterThan(30, count($pages));
        $this->assertSame([], $outside, "A page makes the browser contact an outside address:\n" . implode("\n", $outside));
    }
}
