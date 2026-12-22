<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->get('/users')->assertRedirect('/login');
    }

    public function test_there_is_no_public_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_a_user_can_log_in_and_out(): void
    {
        $user = $this->rep(['email' => 'rep@example.com']);

        $this->get('/login')->assertOk();
        $before = session()->getId();

        $this->post('/login', ['email' => 'REP@example.com', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($before, session()->getId());

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_deactivated_user_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['email' => 'old@example.com']);

        $this->post('/login', ['email' => 'old@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_user_who_is_deactivated_while_logged_in_is_signed_out(): void
    {
        $user = $this->rep();
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_attempts_are_limited(): void
    {
        $this->rep(['email' => 'rep@example.com']);

        foreach (range(1, 5) as $ignored) {
            $this->post('/login', ['email' => 'rep@example.com', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'rep@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_password_reset_by_email(): void
    {
        Notification::fake();
        $user = $this->rep(['email' => 'rep@example.com']);

        $this->post('/forgot-password', ['email' => 'rep@example.com'])->assertSessionHas('success');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user) {
            $this->get("/reset-password/{$mail->token}?email={$user->email}")->assertOk();
            $this->post('/reset-password', [
                'token' => $mail->token,
                'email' => $user->email,
                'password' => 'a-brand-new-one',
                'password_confirmation' => 'a-brand-new-one',
            ])->assertRedirect('/login');

            return true;
        });

        $this->assertTrue(Hash::check('a-brand-new-one', $user->fresh()->password));
    }

    public function test_password_reset_does_not_reveal_which_emails_exist(): void
    {
        Notification::fake();
        User::factory()->inactive()->create(['email' => 'old@example.com']);

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHas('success')->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/forgot-password', ['email' => 'old@example.com'])->assertSessionHas('success')->assertSessionHasNoErrors()->assertRedirect();

        Notification::assertNothingSent();
    }

    public function test_a_user_can_change_their_own_password(): void
    {
        $user = $this->rep();

        $this->actingAs($user)->put('/password', [
            'current_password' => 'wrong', 'password' => 'a-brand-new-one', 'password_confirmation' => 'a-brand-new-one',
        ])->assertSessionHasErrors('current_password');

        $this->put('/password', [
            'current_password' => 'password', 'password' => 'a-brand-new-one', 'password_confirmation' => 'a-brand-new-one',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue(Hash::check('a-brand-new-one', $user->fresh()->password));
        $this->get('/dashboard')->assertOk();
    }

    public function test_the_command_creates_an_admin_and_asks_for_the_password(): void
    {
        $this->artisan('crm:create-admin')
            ->expectsQuestion('Name', 'Asha')
            ->expectsQuestion('Email', 'asha@example.com')
            ->expectsQuestion('Password (at least 10 characters)', 'long-enough-1')
            ->expectsQuestion('Type the password again', 'long-enough-1')
            ->assertSuccessful();

        $admin = User::firstWhere('email', 'asha@example.com');
        $this->assertSame(Role::Admin, $admin->role);
        $this->assertTrue(Hash::check('long-enough-1', $admin->password));
    }

    public function test_the_command_refuses_a_short_password(): void
    {
        $this->artisan('crm:create-admin')
            ->expectsQuestion('Name', 'Asha')
            ->expectsQuestion('Email', 'asha@example.com')
            ->expectsQuestion('Password (at least 10 characters)', 'short')
            ->expectsQuestion('Type the password again', 'short')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_pages_send_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
    }
}
