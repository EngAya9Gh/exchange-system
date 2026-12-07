<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PaymentReceivedNotification;
use Tests\TestCase;

/**
 * «تم استلام دفعة» reaches the bell and, since 2026-12-07, the phone: the method shows by its name, not its code.
 */
class PaymentReceivedNoticeTest extends TestCase
{
    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=ar');
        parent::setUp();
        app()->setLocale('ar');
    }

    public function test_the_method_shows_by_its_name(): void
    {
        $data = (new PaymentReceivedNotification(500, 'sham_cash'))->toArray(new User());
        $this->assertSame(__('messages.payment_received_title'), $data['title']);
        $this->assertSame('تم استلام دفعة بقيمة 500.00 عبر ' . __('messages.method_sham'), $data['message']);
        $this->assertStringNotContainsString('sham_cash', $data['message']);

        $this->assertStringEndsWith(__('messages.method_orbit'), (new PaymentReceivedNotification(10, 'orbit'))->toArray(new User())['message']);
        $this->assertStringEndsWith(__('messages.method_sham'), (new PaymentReceivedNotification(10, 'sham'))->toArray(new User())['message']);
        // a method an agency named itself stays as written
        $this->assertStringEndsWith('بنك البركة', (new PaymentReceivedNotification(10, 'بنك البركة'))->toArray(new User())['message']);
    }
}
