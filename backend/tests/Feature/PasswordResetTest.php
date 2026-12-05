<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Forgot / reset password for customers (approved 2026-12-04). */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function customer(array $attributes = []): User
    {
        $user = new User(array_merge(['name' => 'Lina Customer', 'email' => 'lina@example.test', 'password' => 'oldpass123'], $attributes));
        $user->forceFill(['role' => User::ROLE_CUSTOMER, 'is_active' => true])->save();

        return $user;
    }

    public function test_a_customer_gets_a_reset_link_pointing_to_the_frontend(): void
    {
        Notification::fake();
        $user = $this->customer();

        $this->postJson('/api/auth/forgot-password', ['email' => 'lina@example.test'])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $url = $n->toMail($user)->actionUrl;

            return str_starts_with($url, config('fiesta.frontend_url').'/reset-password?token=')
                && ! str_contains($url, 'lina%40example.test') && ! str_contains($url, 'lina@example.test');
        });
    }

    public function test_the_answer_is_the_same_for_unknown_emails_and_other_roles(): void
    {
        Notification::fake();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'adminpass123']);
        $admin->forceFill(['role' => 'admin', 'is_active' => true])->save();

        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.test'])->assertOk()->json('message');
        $adminAnswer = $this->postJson('/api/auth/forgot-password', ['email' => 'admin@example.test'])->assertOk()->json('message');

        $this->assertSame($unknown, $adminAnswer);
        Notification::assertNothingSent();
    }

    public function test_a_valid_link_sets_the_new_password_and_can_be_used_once(): void
    {
        Notification::fake();
        $user = $this->customer();
        $this->postJson('/api/auth/forgot-password', ['email' => 'lina@example.test']);

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $payload = ['token' => $token, 'email' => 'lina@example.test', 'password' => 'newpass456', 'password_confirmation' => 'newpass456'];
        $this->postJson('/api/auth/reset-password', $payload)->assertOk();
        $this->assertTrue(Hash::check('newpass456', $user->fresh()->password));

        // The same link cannot be used again.
        $this->postJson('/api/auth/reset-password', [...$payload, 'password' => 'another789', 'password_confirmation' => 'another789'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_a_wrong_token_or_weak_password_is_refused(): void
    {
        $this->customer();

        $this->postJson('/api/auth/reset-password', ['token' => 'wrong', 'email' => 'lina@example.test', 'password' => 'newpass456', 'password_confirmation' => 'newpass456'])
            ->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('/api/auth/reset-password', ['token' => 'x', 'email' => 'lina@example.test', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertStatus(422)->assertJsonValidationErrors('password');
    }

    public function test_messages_follow_the_site_language(): void
    {
        $this->postJson('/api/auth/forgot-password', ['email' => 'nobody@example.test'], ['Accept-Language' => 'ar'])
            ->assertOk()->assertJsonPath('message', 'إذا كان هناك حساب بهذا البريد الإلكتروني، فقد أرسلنا إليه رابطاً لإعادة تعيين كلمة المرور.');
    }
}
