<?php

namespace Tests\Feature;

use App\Models\Transfer;
use App\Models\User;
use App\Support\TelegramWebhookGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** «لازم يكون مشفّر… اغلق كل الثغرات» (2026-12-07): what an outsider could reach without an account */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('Super Admin', 'web');
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');
        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');
        $this->customer = User::factory()->create(['balance' => 1000]);
        $this->customer->assignRole('Customer');

        config(['services.telegram.bot_token' => '123456:TEST-TOKEN']);
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => true, 'description' => 'Webhook was set'])]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ROUTING_LOCALE');
    }

    protected function pendingTransfer(): Transfer
    {
        $id = DB::table('transfers')->insertGetId([
            'transfer_number' => 'TR-1001', 'user_id' => $this->customer->id, 'sender_name' => 'A', 'sender_phone' => '1',
            'recipient_name' => 'B', 'recipient_phone' => '2', 'amount' => 100, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Transfer::findOrFail($id);
    }

    /** A «✅ قبول» press as Telegram would send it */
    protected function approvePress(Transfer $transfer, array $headers = [])
    {
        return $this->postJson('/webhook/telegram', ['callback_query' => [
            'id' => 'cb1', 'data' => 'approve_transfer_' . $transfer->id, 'from' => ['id' => 1, 'first_name' => 'X'],
            'message' => ['message_id' => 5, 'chat' => ['id' => 99], 'text' => 'transfer'],
        ]], $headers);
    }

    public function test_a_forged_button_press_does_not_approve_a_transfer(): void
    {
        $transfer = $this->pendingTransfer();
        TelegramWebhookGuard::register('https://example.test/telegram-webhook.php');

        $this->approvePress($transfer)->assertForbidden();
        $this->approvePress($transfer, ['X-Telegram-Bot-Api-Secret-Token' => 'guessed'])->assertForbidden();
        $this->assertSame('pending', $transfer->fresh()->status);

        // The real Telegram (with the secret it was given) still works
        $this->approvePress($transfer, ['X-Telegram-Bot-Api-Secret-Token' => TelegramWebhookGuard::secret()])->assertOk();
        $this->assertSame('received', $transfer->fresh()->status);
    }

    /** No grace period: right after the deploy, before anyone opens the setup link, a forged press is refused */
    public function test_a_forged_press_is_refused_even_before_the_webhook_is_set_again(): void
    {
        $transfer = $this->pendingTransfer();
        $this->approvePress($transfer)->assertForbidden();
        // «❌ رفض» would also give the amount back to the customer's balance
        $this->postJson('/webhook/telegram', ['callback_query' => ['id' => 'cb1', 'data' => 'reject_transfer_' . $transfer->id,
            'message' => ['message_id' => 5, 'chat' => ['id' => 99], 'text' => 'transfer']]])->assertForbidden();
        $this->assertSame('pending', $transfer->fresh()->status);
        $this->assertSame(1000.0, (float) $this->customer->fresh()->balance);
    }

    public function test_only_our_main_admin_sets_the_webhook_and_it_carries_the_secret(): void
    {
        $this->get('/setup-telegram-webhook')->assertRedirect();
        $this->actingAs($this->customer)->get('/setup-telegram-webhook')->assertForbidden();
        Http::assertNothingSent();

        $this->actingAs($this->admin)->get('/setup-telegram-webhook')->assertOk()->assertJson(['ok' => true, 'secured' => true])
            ->assertDontSee(TelegramWebhookGuard::secret());
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/setWebhook')
            && $r['secret_token'] === TelegramWebhookGuard::secret()
            && str_ends_with($r['url'], '/telegram-webhook.php'));
    }

    public function test_a_new_bot_token_gives_a_new_secret(): void
    {
        $before = TelegramWebhookGuard::secret();
        config(['services.telegram.bot_token' => '123456:NEW-TOKEN']);
        $this->assertNotSame($before, TelegramWebhookGuard::secret());
    }

    public function test_the_bill_provider_balance_is_not_public(): void
    {
        $this->get('/ar/fatura-test-balance')->assertRedirect();
        $this->actingAs($this->customer)->get('/ar/fatura-test-balance')->assertForbidden();
    }

    public function test_the_leftover_files_are_gone_and_the_deploy_secret_is_not_in_the_code(): void
    {
        $this->assertFileDoesNotExist(base_path('auto_update_webhook.sh'));
        $this->assertFileDoesNotExist(public_path('webhook_test.php'));
        $deploy = file_get_contents(public_path('deploy.php'));
        $this->assertStringNotContainsString('vcmoneytransfer_secure_webhook', $deploy);
        $this->assertStringContainsString('DEPLOY_WEBHOOK_SECRET', $deploy);
    }
}
