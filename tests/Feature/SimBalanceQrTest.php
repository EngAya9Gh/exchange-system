<?php

namespace Tests\Feature;

use App\Models\Agency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «رمز الصفحة» on the public balance page (2026-12-11): a QR code that opens the page, in the page's language,
 * with download and copy-link. Never on an agency's link: there the page carries the agency's number, not ours.
 */
class SimBalanceQrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        // The localized routes are registered for one language per boot
        putenv('ROUTING_LOCALE=' . (str_contains($this->name(), 'turkish') ? 'tr' : 'ar'));
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ROUTING_LOCALE');
    }

    protected function assertPageShowsItsCode(string $locale): void
    {
        $this->assertFileExists(public_path("qrcode_sim_balance_{$locale}.png"));

        $this->get("/{$locale}/sim-balance")->assertOk()
            ->assertSee("qrcode_sim_balance_{$locale}.png", false)
            ->assertSee("download=\"qr-sim-balance-{$locale}.png\"", false)
            ->assertSee(__('messages.sim_public_share_title', [], $locale))
            ->assertSee(__('messages.sim_public_share_copy', [], $locale));
    }

    public function test_our_arabic_page_shows_its_code(): void
    {
        $this->assertPageShowsItsCode('ar');
    }

    public function test_our_turkish_page_shows_its_code(): void
    {
        $this->assertPageShowsItsCode('tr');
    }

    public function test_an_agency_link_shows_no_code_of_ours(): void
    {
        Agency::create(['name' => 'محمد للاتصالات', 'slug' => 'mohammed', 'whatsapp' => '905551112233']);

        $this->get('/ar/sim-balance?a=mohammed')->assertOk()
            ->assertSee('wa.me/905551112233', false)
            ->assertDontSee('qrcode_sim_balance_', false)
            ->assertDontSee(__('messages.sim_public_share_title', [], 'ar'));
    }
}
