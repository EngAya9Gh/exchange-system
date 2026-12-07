<?php

namespace Tests\Feature;

use App\Livewire\Admin\PushBroadcast;
use App\Models\Agency;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\WebPushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** «اشترك في الإشعارات» (2026-12-07): notifications on the phone/computer, like other stores */
class WebPushTest extends TestCase
{
    use RefreshDatabase;

    protected FakeWebPushService $push;
    protected User $admin;
    protected User $customer;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Super Admin', 'Agent', 'Customer'] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');
        $this->customer = User::factory()->create(['is_active' => true]);
        $this->customer->assignRole('Customer');

        $this->push = new FakeWebPushService();
        $this->app->instance(WebPushService::class, $this->push);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ROUTING_LOCALE');
    }

    protected function device(User $user, string $name): PushSubscription
    {
        return app(WebPushService::class)->subscribe($user, [
            'endpoint' => "https://push.example.test/{$name}",
            'keys' => ['p256dh' => 'BPublicKey' . $name, 'auth' => 'auth' . $name],
            'contentEncoding' => 'aes128gcm',
        ]);
    }

    public function test_a_device_that_accepts_is_kept_for_the_account_signed_in_on_it(): void
    {
        $body = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'BKey', 'auth' => 'secret'], 'contentEncoding' => 'aes128gcm'];

        // Signed out: to the sign-in page, nothing kept
        $this->postJson('/push/subscriptions', $body)->assertRedirect();
        $this->getJson('/push/key')->assertRedirect();
        $this->assertSame(0, PushSubscription::count());

        $this->actingAs($this->customer)->postJson('/push/subscriptions', $body)->assertOk();
        $this->assertSame($this->customer->id, PushSubscription::sole()->user_id);

        // The same phone, now signed in to another account: it moves (one row per device)
        $other = User::factory()->create();
        $this->actingAs($other)->postJson('/push/subscriptions', $body)->assertOk();
        $this->assertSame($other->id, PushSubscription::sole()->user_id);

        // Refused (this site answers a refused form with a redirect): an address without https, or without its keys
        $this->actingAs($other)->postJson('/push/subscriptions', ['endpoint' => 'http://insecure.test/x'] + $body)->assertRedirect();
        $this->actingAs($other)->postJson('/push/subscriptions', ['endpoint' => 'https://x.test/1'])->assertRedirect();
        $this->assertSame(['https://fcm.googleapis.com/fcm/send/abc'], PushSubscription::pluck('endpoint')->all());

        // The site's key: made once, the same afterwards
        $key = $this->actingAs($other)->getJson('/push/key')->assertOk()->json('key');
        $this->assertNotEmpty($key);
        $this->app->instance(WebPushService::class, new FakeWebPushService());
        $this->assertSame($key, $this->actingAs($other)->getJson('/push/key')->json('key'));
        $this->assertSame(1, Setting::where('key', WebPushService::KEYS_SETTING)->count());
    }

    public function test_what_reaches_the_bell_also_reaches_the_phone(): void
    {
        $this->device($this->customer, 'phone');
        $this->device($this->customer, 'laptop');

        $this->customer->notify(new BellNotice('تم تنفيذ طلبك', 'باقة 20GB على الرقم 5551234567', url('/sims')));

        $this->assertCount(2, $this->push->sent);
        $payload = $this->push->sent[0]['payload'];
        $this->assertSame('تم تنفيذ طلبك', $payload['title']);
        $this->assertSame('باقة 20GB على الرقم 5551234567', $payload['body']);
        $id = $this->customer->notifications()->sole()->id;
        $this->assertSame(route('push.open', ['notification' => $id]), $payload['url']);
        $this->assertStringContainsString('logo.png', $payload['icon']);

        // No device: nothing is sent
        $this->push->sent = [];
        User::factory()->create()->notify(new BellNotice('x', 'y'));
        $this->assertSame([], $this->push->sent);
    }

    public function test_an_agency_user_gets_the_agency_icon_never_ours(): void
    {
        $owner = User::factory()->create();
        $agency = Agency::create(['name' => 'محمد للاتصالات', 'slug' => 'mohammed', 'whatsapp' => '905551112233', 'owner_user_id' => $owner->id]);
        $member = User::factory()->create(['agency_id' => $agency->id]);
        $this->device($member, 'm');

        $member->notify(new BellNotice('تم', 'طلبك'));

        $this->assertStringNotContainsString('logo.png', $this->push->sent[0]['payload']['icon']);
        $this->assertSame($agency->iconUrl(), $this->push->sent[0]['payload']['icon']);
    }

    public function test_tapping_it_opens_its_page_and_marks_it_read(): void
    {
        $this->customer->notify(new BellNotice('a', 'b', url('/sims')));
        $this->customer->notify(new BellNotice('c', 'd', 'https://elsewhere.test/page'));
        [$foreign, $ours] = [$this->customer->notifications()->get()[0], $this->customer->notifications()->get()[1]];
        if (($ours->data['url'] ?? '') !== url('/sims')) {
            [$foreign, $ours] = [$ours, $foreign];
        }

        $this->actingAs($this->customer)->get(route('push.open', ['notification' => $ours->id]))->assertRedirect(url('/sims'));
        $this->assertNotNull($ours->fresh()->read_at);
        $this->actingAs($this->customer)->get(route('push.open', ['notification' => $foreign->id]))->assertRedirect(url('/'));

        // Someone else's notification
        $this->actingAs(User::factory()->create())->get(route('push.open', ['notification' => $ours->id]))->assertNotFound();
    }

    public function test_news_go_to_our_customers_only_and_only_our_main_admin_sends_them(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $owner->assignRole('Customer');
        $agency = Agency::create(['name' => 'وكالة', 'slug' => 'w', 'whatsapp' => '905551112233', 'owner_user_id' => $owner->id]);
        $owner->update(['agency_id' => $agency->id]);
        $member = User::factory()->create(['agency_id' => $agency->id, 'is_active' => true]);
        $staff = User::factory()->create();
        $staff->assignRole('Agent');
        $stopped = User::factory()->create(['is_active' => false]);
        foreach ([$this->customer, $owner, $member, $staff, $stopped, $this->admin] as $i => $user) {
            $this->device($user, 'd' . $i);
        }

        Livewire::actingAs($staff)->test(PushBroadcast::class)->assertForbidden();
        Livewire::actingAs($this->customer)->test(PushBroadcast::class)->assertForbidden();

        // A trial on my own devices first
        Livewire::actingAs($this->admin)->test(PushBroadcast::class)
            ->assertSee(__('messages.push_audience_customers', ['count' => 2]))
            ->set('audience', 'me')->set('title', 'تجربة')->set('body', 'نص')->call('send')->assertHasNoErrors();
        $this->assertSame([$this->admin->id], array_column($this->push->sent, 'user'));

        // Then all: our customer and the agency owner; not the agency's user, our team or a stopped account
        $this->push->sent = [];
        RateLimiter::clear('push-broadcast:' . $this->admin->id);
        Livewire::actingAs($this->admin)->test(PushBroadcast::class)
            ->set('title', 'عرض اليوم')->set('body', 'خصم 10%')->set('link', '/sims')->call('send')->assertHasNoErrors()
            ->assertSee(__('messages.push_sent_result', ['count' => 2]));
        $this->assertEqualsCanonicalizing([$this->customer->id, $owner->id], array_column($this->push->sent, 'user'));
        $this->assertSame(url('/sims'), $this->push->sent[0]['payload']['url']);
        $this->assertSame('عرض اليوم', $this->push->sent[0]['payload']['title']);

        // A double click sends once
        Livewire::actingAs($this->admin)->test(PushBroadcast::class)
            ->set('title', 'مرة ثانية')->set('body', 'x')->call('send')->assertHasErrors('title');
        $this->assertCount(2, $this->push->sent);

        // Only pages of our site
        RateLimiter::clear('push-broadcast:' . $this->admin->id);
        foreach (['https://evil.test/x', url('/') . '.evil.test/x', '//evil.test/x', 'javascript:alert(1)'] as $link) {
            Livewire::actingAs($this->admin)->test(PushBroadcast::class)
                ->set('title', 't')->set('body', 'b')->set('link', $link)->call('send')->assertHasErrors('link');
        }
        Livewire::actingAs($this->admin)->test(PushBroadcast::class)->set('title', '')->set('body', '')->call('send')
            ->assertHasErrors(['title', 'body']);
    }

    public function test_a_device_that_left_is_forgotten(): void
    {
        $this->device($this->customer, 'gone');
        $this->device($this->customer, 'here');
        $this->push->expire = ['https://push.example.test/gone'];

        $this->customer->notify(new BellNotice('a', 'b'));

        $this->assertSame(['https://push.example.test/here'], PushSubscription::pluck('endpoint')->all());
    }

    public function test_the_bar_asks_signed_in_accounts_only(): void
    {
        $this->get('/login')->assertOk()->assertDontSee(__('messages.push_prompt_title'));

        $this->actingAs($this->customer)->get('/ar/apps')->assertOk()
            ->assertSee(__('messages.push_prompt_title'))
            ->assertSee(__('messages.push_prompt_body'))
            ->assertSee('x-data="pushPrompt(', false);

        // An agency's user: no offers of ours promised
        $owner = User::factory()->create();
        $agency = Agency::create(['name' => 'وكالة', 'slug' => 'w2', 'whatsapp' => '905551112233', 'owner_user_id' => $owner->id]);
        $member = User::factory()->create(['agency_id' => $agency->id]);
        $member->assignRole('Customer');
        $this->actingAs($member)->get('/ar/sims')->assertOk()
            ->assertSee(__('messages.push_prompt_body_agency'))
            ->assertDontSee(__('messages.push_prompt_body'));

        $worker = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("addEventListener('push'", $worker);
        $this->assertStringContainsString("addEventListener('notificationclick'", $worker);
    }

    /** The real sending: our key pair is valid, and a payload is encrypted for a browser's key */
    public function test_the_real_library_signs_and_encrypts(): void
    {
        $keys = (new WebPushService())->keys();
        $this->assertSame(87, strlen($keys['publicKey'])); // 65 bytes, base64url

        $browser = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $details = openssl_pkey_get_details($browser)['ec'];
        $p256dh = rtrim(strtr(base64_encode("\x04" . str_pad($details['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['y'], 32, "\0", STR_PAD_LEFT)), '+/', '-_'), '=');
        $auth = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        $encrypted = \Minishlink\WebPush\Encryption::encrypt('{"title":"t"}', $p256dh, $auth, \Minishlink\WebPush\ContentEncoding::aes128gcm);
        $this->assertNotEmpty($encrypted['cipherText']);

        $vapid = \Minishlink\WebPush\VAPID::validate(['subject' => 'https://example.test'] + $keys);
        $headers = \Minishlink\WebPush\VAPID::getVapidHeaders('https://fcm.googleapis.com', $vapid['subject'],
            $vapid['publicKey'], $vapid['privateKey'], \Minishlink\WebPush\ContentEncoding::aes128gcm);
        $this->assertStringStartsWith('vapid t=', $headers['Authorization']);
    }
}

/** Records what would be sent, instead of calling the browsers' push services */
class FakeWebPushService extends WebPushService
{
    /** @var list<array{user: int, endpoint: string, payload: array}> */
    public array $sent = [];

    /** @var list<string> endpoints the push service says are gone */
    public array $expire = [];

    protected function deliver(Collection $subscriptions, string $payload): array
    {
        foreach ($subscriptions as $subscription) {
            $this->sent[] = ['user' => $subscription->user_id, 'endpoint' => $subscription->endpoint, 'payload' => json_decode($payload, true)];
        }

        return array_values(array_intersect($subscriptions->pluck('endpoint')->all(), $this->expire));
    }
}

class BellNotice extends Notification
{
    public function __construct(protected string $title, protected string $message, protected ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return array_filter(['title' => $this->title, 'message' => $this->message, 'url' => $this->url]);
    }
}
