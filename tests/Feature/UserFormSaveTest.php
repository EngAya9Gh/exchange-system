<?php

namespace Tests\Feature;

use App\Livewire\Admin\UserManagement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** «اعمل باسورد جديد للمستخدم ولكن لا يعمل الحفظ» (2026-12-06): a new password from the edit-user form */
class UserFormSaveTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('ar');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['manage_users', 'manage_sims', 'receive_telegram_alerts'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        Role::findOrCreate('Super Admin', 'web')->givePermissionTo('manage_users');
        Role::findOrCreate('Agent', 'web');
        Role::findOrCreate('Customer', 'web');

        $this->admin = User::factory()->create();
        $this->admin->assignRole('Super Admin');

        $this->user = User::factory()->create(['name' => 'ياسر الحسين', 'username' => 'Hfsghs', 'phone' => '536 780 39 28', 'email' => null]);
        $this->user->assignRole('Customer');
    }

    protected function newPassword(string $password)
    {
        return Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->user->id)
            ->set('password', $password)
            ->call('saveUser');
    }

    public function test_a_new_password_is_saved(): void
    {
        $this->newPassword('Ahmad2026')->assertHasNoErrors()->assertSet('showFormModal', false);
        $this->assertTrue(Hash::check('Ahmad2026', $this->user->fresh()->password));

        // And he signs in with it
        auth()->logout();
        $this->post('/login', ['username' => 'Hfsghs', 'password' => 'Ahmad2026']);
        $this->assertAuthenticatedAs($this->user->fresh());
    }

    public function test_a_balance_with_three_decimals_does_not_matter(): void
    {
        $this->user->update(['balance' => 12.345]);
        $this->newPassword('Ahmad2026')->assertHasNoErrors();
        $this->assertTrue(Hash::check('Ahmad2026', $this->user->fresh()->password));
        $this->assertEquals(12.345, (float) $this->user->fresh()->balance);
    }

    public function test_a_short_password_says_why_in_words(): void
    {
        $before = $this->user->password;
        $this->newPassword('123456')
            ->assertHasErrors('password')
            ->assertSet('formTab', 'account')
            ->assertSee(__('messages.user_password_short', ['min' => UserManagement::PASSWORD_MIN]))
            ->assertDontSee('validation.min');
        $this->assertSame($before, $this->user->fresh()->password);
    }

    public function test_a_stored_email_that_blocks_the_save_is_shown_and_can_be_fixed(): void
    {
        DB::table('users')->where('id', $this->user->id)->update(['email' => 'yaser hussein@gmail']);

        $form = $this->newPassword('Ahmad2026')
            ->assertHasErrors('email')
            ->assertSet('formTab', 'account')
            ->assertSeeHtml('wire:model="email"')    // the field is there to fix it
            ->assertSee(__('validation.email', ['attribute' => __('validation.attributes.email')]))
            ->assertDontSee('validation.email');

        $form->set('email', ' Yaser@Gmail.com ')->call('saveUser')->assertHasNoErrors();
        $this->assertSame('yaser@gmail.com', $this->user->fresh()->email);
        $this->assertTrue(Hash::check('Ahmad2026', $this->user->fresh()->password));
    }

    public function test_the_form_shows_the_rule_and_leaves_checking_to_the_server(): void
    {
        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->call('editUser', $this->user->id)
            ->assertSeeHtml('novalidate')
            ->assertSee(__('messages.user_password_hint', ['min' => UserManagement::PASSWORD_MIN]))
            ->assertSee(__('messages.user_email_hint'))
            ->assertDontSeeHtml('step="0.01"');
    }

    public function test_every_screen_reads_its_errors_in_its_own_language(): void
    {
        foreach (['ar' => 'كلمة المرور', 'tr' => 'Şifre', 'en' => 'password'] as $locale => $field) {
            app()->setLocale($locale);
            $message = Validator::make(['password' => '123'], ['password' => 'min:8'])->errors()->first('password');
            $this->assertStringNotContainsString('validation.', $message, $locale);
            $this->assertStringContainsString($field, $message, $locale);
            $this->assertStringContainsString('8', $message, $locale);
        }
    }

    /** «عمود لتاريخ إنشاء الحساب» (2026-12-06) */
    public function test_the_list_shows_when_each_account_was_created(): void
    {
        $this->user->forceFill(['created_at' => now()->subDays(3)->setTime(14, 30)])->save();

        Livewire::actingAs($this->admin)->test(UserManagement::class)
            ->assertSee(__('messages.users_col_created'))
            ->assertSee(now()->subDays(3)->format('Y-m-d'))
            ->assertSee('14:30')
            ->assertSee(now()->subDays(3)->setTime(14, 30)->locale('ar')->diffForHumans());
    }
}
