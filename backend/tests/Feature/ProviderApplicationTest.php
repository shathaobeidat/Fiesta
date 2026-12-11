<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ProviderApplicationDecision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A provider applies from the website, waits for an admin, and can use the workspace only
 * once approved (2026-12-08).
 */
class ProviderApplicationTest extends TestCase
{
    use RefreshDatabase;

    private array $origin = ['Origin' => 'http://localhost:5175', 'Referer' => 'http://localhost:5175/'];

    private function apply(array $overrides = [])
    {
        return $this->withHeaders($this->origin)->postJson('/api/auth/register-provider', array_merge([
            'name' => 'Rana Khalil',
            'email' => 'rana@example.test',
            'phone' => '+962790000333',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
            'business_name' => 'Rana Cakes',
            'business_city' => 'Amman',
            'role' => 'admin',
            'vendor_approval_status' => 'approved',
        ], $overrides));
    }

    private function admin(): User
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'Secret123']);
        $admin->forceFill(['role' => 'admin', 'is_active' => true])->save();

        return $admin;
    }

    public function test_an_application_creates_a_pending_provider_that_is_not_signed_in(): void
    {
        $this->apply()->assertCreated()->assertJsonPath('data.approval_status', 'pending');

        $user = User::where('email', 'rana@example.test')->sole();
        $this->assertSame('vendor', $user->role);
        $this->assertSame('pending', $user->vendor_approval_status);
        $this->assertSame('Rana Cakes', $user->business_name);
        $this->assertGuest('web');

        $this->apply()->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->apply(['email' => 'other@example.test', 'business_name' => '', 'phone' => ''])->assertUnprocessable()
            ->assertJsonValidationErrors(['business_name', 'phone']);
    }

    public function test_a_pending_or_rejected_provider_is_told_why_only_with_the_right_password(): void
    {
        $this->apply()->assertCreated();
        $login = fn ($password) => $this->withHeaders($this->origin)->postJson('/api/auth/login', ['email' => 'rana@example.test', 'password' => $password]);

        $login('Secret123')->assertUnprocessable()->assertJsonPath('errors.email.0', "Your provider application is waiting for Fiesta's approval. We will email you once it is reviewed.");
        $login('wrong-pass1')->assertUnprocessable()->assertJsonPath('errors.email.0', 'The email or password is incorrect.');
        $this->assertGuest('web');

        User::where('email', 'rana@example.test')->update(['vendor_approval_status' => 'rejected']);
        $login('Secret123')->assertUnprocessable()->assertJsonPath('errors.email.0', 'Your provider application was not approved. Please contact Fiesta for details.');
    }

    public function test_the_admin_approves_and_the_provider_reaches_the_workspace(): void
    {
        Notification::fake();
        $this->apply()->assertCreated();
        $vendor = User::where('email', 'rana@example.test')->sole();

        $this->actingAs($vendor)->getJson('/api/vendor/overview')->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->getJson('/api/admin/vendors?approval=pending')->assertOk()->assertJsonPath('data.0.id', $vendor->id);
        $this->actingAs($admin)->patchJson("/api/admin/vendors/{$vendor->id}/approval", ['approval_status' => 'approved'])->assertOk();
        Notification::assertSentTo($vendor, ProviderApplicationDecision::class, fn ($n) => $n->approved === true);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->origin)->postJson('/api/auth/login', ['email' => 'rana@example.test', 'password' => 'Secret123'])
            ->assertOk()->assertJsonPath('data.role', 'vendor');
        $this->getJson('/api/vendor/overview')->assertOk();
    }

    public function test_a_rejection_is_emailed_too(): void
    {
        Notification::fake();
        $this->apply()->assertCreated();
        $vendor = User::where('email', 'rana@example.test')->sole();

        $this->actingAs($this->admin())->patchJson("/api/admin/vendors/{$vendor->id}/approval", ['approval_status' => 'rejected'])->assertOk();
        Notification::assertSentTo($vendor, ProviderApplicationDecision::class, fn ($n) => $n->approved === false);
    }
}
