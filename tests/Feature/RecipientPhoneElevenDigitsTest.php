<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Customer\NewTransferRequest;
use App\Models\ExchangeRate;
use App\Models\Transfer;
use App\Models\User;
use App\Support\RecipientPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * «هاتف المستفيد» of a Vodafone Cash transfer: 11 digits only (requested 2026-12-07), in the customer's form and in
 * «تسجيل حوالة جديدة» on the admin dashboard. The same number typed with Arabic digits, spaces or +20 is kept as 01….
 */
class RecipientPhoneElevenDigitsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['*' => Http::response(['status' => true], 200)]);
        Notification::fake();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Role::findOrCreate('Super Admin', 'web');
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create(['name' => 'Admin']);
        $this->admin->assignRole('Super Admin');
        $this->customer = User::factory()->create(['name' => 'Shop', 'username' => 'shop', 'balance' => 5000]);
        $this->customer->assignRole('Customer');

        ExchangeRate::updateOrCreate(['from_currency' => 'TRY', 'to_currency' => 'EGP'], ['rate' => 1.70]);
    }

    protected function customerSends(string $phone)
    {
        return Livewire::actingAs($this->customer)->test(NewTransferRequest::class)
            ->set('recipient_name', 'Ali')
            ->set('recipient_phone', $phone)
            ->set('amount', 100)
            ->call('submitRequest');
    }

    public function test_the_number_is_written_as_kept(): void
    {
        $this->assertSame('01012345678', RecipientPhone::normalize('01012345678'));
        $this->assertSame('01012345678', RecipientPhone::normalize('٠١٠١٢٣٤٥٦٧٨'));
        $this->assertSame('01012345678', RecipientPhone::normalize(' 010 1234-5678 '));
        $this->assertSame('01012345678', RecipientPhone::normalize('+20 101 234 5678'));
        $this->assertSame('01012345678', RecipientPhone::normalize('00201012345678'));
        $this->assertSame('01012345678', RecipientPhone::normalize('+20 01012345678'));
        $this->assertSame('05321234567', RecipientPhone::normalize('+90 532 123 45 67'));
        // a wrong count is not "fixed"
        $this->assertSame('0101234567', RecipientPhone::normalize('0101234567'));
        $this->assertSame('010123456789', RecipientPhone::normalize('010123456789'));
        $this->assertSame('0101234567a', RecipientPhone::normalize('0101234567a'));
        $this->assertSame('+20101234567', RecipientPhone::normalize('+20 101 234 567')); // +20 and 9 digits: not a number
    }

    public function test_the_customer_sends_with_11_digits_only(): void
    {
        foreach (['0101234567', '010123456789', '0101234567a', '+20 101 234 567'] as $wrong) {
            $this->customerSends($wrong)->assertHasErrors(['recipient_phone' => 'regex'])
                ->assertSee(__('messages.recipient_phone_11_digits'));
        }
        $this->assertSame(0, Transfer::count());

        $this->customerSends('01012345678')->assertHasNoErrors();
        $this->customerSends('+20 101 234 5678')->assertHasNoErrors();
        $this->customerSends('٠١٠١٢٣٤٥٦٧٨')->assertHasNoErrors();

        $this->assertSame(['01012345678'], Transfer::pluck('recipient_phone')->unique()->values()->all());
        $this->assertSame(3, Transfer::count());
    }

    public function test_the_admin_registers_with_11_digits_only(): void
    {
        $register = fn (string $phone) => Livewire::actingAs($this->admin)->test(AdminDashboard::class)
            ->set('recipient_name', 'Ali')
            ->set('recipient_phone', $phone)
            ->set('destination', __('messages.all_governorates_vodafone'))
            ->set('amount', 100)
            ->call('submitManualTransfer');

        $register('0101234567')->assertHasErrors(['recipient_phone' => 'regex']);
        $register('010123456789')->assertHasErrors(['recipient_phone' => 'regex']);
        $this->assertSame(0, Transfer::count());

        $register('+20 1012345678')->assertHasNoErrors(['recipient_phone']);
        $this->assertSame('01012345678', Transfer::value('recipient_phone'));
    }

    public function test_both_forms_show_the_11_digit_field(): void
    {
        Livewire::actingAs($this->customer)->test(NewTransferRequest::class)
            ->assertSeeHtml('inputmode="numeric"')
            ->assertSeeHtml('placeholder="01XXXXXXXXX"')
            ->assertSee(__('messages.recipient_phone_hint'))
            ->assertDontSeeHtml('placeholder="+20..."');

        Livewire::actingAs($this->admin)->test(AdminDashboard::class)->set('activeTab', 'new_transfer')
            ->assertSeeHtml('placeholder="01XXXXXXXXX"')
            ->assertDontSeeHtml('placeholder="05xxxxxxxx"');
    }
}
