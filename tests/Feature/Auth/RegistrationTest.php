<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response
            ->assertOk()
            ->assertSeeVolt('pages.auth.register');
    }

    public function test_new_users_can_register(): void
    {
        \Spatie\Permission\Models\Role::findOrCreate('Customer', 'web');
        \Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web');

        $component = Volt::test('pages.auth.register')
            ->set('name', 'Test User')
            ->set('email', 'test@example.com')
            ->set('phone', '0555 123 45 67')
            ->set('password', 'password')
            ->set('password_confirmation', 'password');

        $component->call('register');

        // A view-only customer account (see SelfRegistrationTest), to the systems' page
        $component->assertRedirect(route('apps', absolute: false));

        $this->assertAuthenticated();
        $this->assertTrue(auth()->user()->isViewOnly());
    }
}
