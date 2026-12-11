<?php

namespace Tests\Feature;

use App\Models\ServiceImage;
use App\Models\User;
use App\Services\Media\ImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/**
 * Images as uploaded files everywhere (2026-12-11): the business logo and portfolio, personal
 * profile pictures, the shared ImageStore rules, and the provider's personal profile.
 */
class ProfileImagesTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    // Tiny real images (the test machine has no GD to draw them).
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    private User $rival;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        Storage::fake(ImageStore::DISK);
        $this->rival = $this->makeUser('vendor', ['business_name' => 'Rival Sweets']);
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    private function img(string $name = 'photo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::PNG));
    }

    private function upload(string $url, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->vendor)->post($url, $data, ['Accept' => 'application/json']);
    }

    public function test_the_business_logo_is_uploaded_replaced_and_removed(): void
    {
        $first = $this->upload('/api/vendor/profile/logo', ['image' => $this->img('logo.png')])->assertOk()->json('data.business_logo_url');
        $path = $this->vendor->fresh()->business_logo;
        $this->assertStringStartsWith("providers/{$this->vendor->id}/logo/", $path);
        $this->assertSame('/storage/'.$path, $first);
        Storage::disk('public')->assertExists($path);

        // Shown on the public pages and in the provider's own profile.
        $this->getJson("/api/providers/{$this->vendor->id}")->assertJsonPath('data.logo', $first);
        $this->actingAs($this->vendor)->getJson('/api/vendor/profile')->assertJsonPath('data.business_logo_url', $first);

        // Replacing deletes the old file.
        $this->upload('/api/vendor/profile/logo', ['image' => $this->img('new.png')])->assertOk();
        $new = $this->vendor->fresh()->business_logo;
        $this->assertNotSame($path, $new);
        Storage::disk('public')->assertMissing($path);
        Storage::disk('public')->assertExists($new);

        $this->actingAs($this->vendor)->deleteJson('/api/vendor/profile/logo')->assertOk()->assertJsonPath('data.business_logo_url', null);
        Storage::disk('public')->assertMissing($new);
        $this->assertNull($this->vendor->fresh()->business_logo);
    }

    public function test_the_portfolio_adds_replaces_and_removes_photos_in_place(): void
    {
        $this->upload('/api/vendor/profile/portfolio', ['images' => [$this->img('a.png'), $this->img('b.png'), $this->img('c.png')]])
            ->assertCreated()->assertJsonCount(3, 'data.portfolio');
        [$a, $b, $c] = $this->vendor->fresh()->portfolio;
        foreach ([$a, $b, $c] as $p) {
            $this->assertStringStartsWith("providers/{$this->vendor->id}/portfolio/", $p);
            Storage::disk('public')->assertExists($p);
        }
        $this->getJson("/api/providers/{$this->vendor->id}")->assertJsonPath('data.portfolio.0', '/storage/'.$a);

        // Replace keeps the place.
        $this->upload('/api/vendor/profile/portfolio/1/replace', ['image' => $this->img('b2.png')])->assertOk();
        $list = $this->vendor->fresh()->portfolio;
        $this->assertSame($a, $list[0]);
        $this->assertNotSame($b, $list[1]);
        Storage::disk('public')->assertMissing($b);

        $this->actingAs($this->vendor)->deleteJson('/api/vendor/profile/portfolio/0')->assertOk()->assertJsonCount(2, 'data.portfolio');
        Storage::disk('public')->assertMissing($a);
        $this->assertSame([$list[1], $c], $this->vendor->fresh()->portfolio);
        $this->actingAs($this->vendor)->deleteJson('/api/vendor/profile/portfolio/9')->assertNotFound();

        // At most 12.
        $this->upload('/api/vendor/profile/portfolio', ['images' => array_map(fn ($i) => $this->img("p{$i}.png"), range(1, 11))])
            ->assertUnprocessable()->assertJsonValidationErrors('images');
        $this->assertCount(2, $this->vendor->fresh()->portfolio);
    }

    public function test_older_photo_links_keep_working_and_are_never_deleted(): void
    {
        $this->vendor->forceFill(['business_logo' => 'https://images.unsplash.com/photo-logo', 'portfolio' => ['https://images.unsplash.com/photo-1']])->save();
        $this->getJson("/api/providers/{$this->vendor->id}")
            ->assertJsonPath('data.logo', 'https://images.unsplash.com/photo-logo')
            ->assertJsonPath('data.portfolio.0', 'https://images.unsplash.com/photo-1');

        $this->upload('/api/vendor/profile/logo', ['image' => $this->img()])->assertOk(); // replaces the link, nothing to delete
        $this->actingAs($this->vendor)->deleteJson('/api/vendor/profile/portfolio/0')->assertOk()->assertJsonPath('data.portfolio', []);
    }

    public function test_a_file_still_used_elsewhere_is_not_deleted(): void
    {
        $this->upload('/api/vendor/profile/logo', ['image' => $this->img()])->assertOk();
        $path = $this->vendor->fresh()->business_logo;
        // The same file is also used as a service photo.
        ServiceImage::create(['service_id' => $this->makeService()->id, 'path' => $path, 'is_primary' => true]);

        $this->actingAs($this->vendor)->deleteJson('/api/vendor/profile/logo')->assertOk();
        Storage::disk('public')->assertExists($path);
    }

    public function test_uploads_are_validated_and_only_for_the_signed_in_provider(): void
    {
        $this->upload('/api/vendor/profile/logo', ['image' => UploadedFile::fake()->create('menu.pdf', 50, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->upload('/api/vendor/profile/logo', ['image' => $this->img()->size(6000)])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->upload('/api/vendor/profile/logo', [])->assertUnprocessable();

        // Each provider only ever changes their own profile (there is no id to point elsewhere).
        $this->upload('/api/vendor/profile/portfolio', ['images' => [$this->img()]], $this->rival)->assertCreated();
        $this->assertNull($this->vendor->fresh()->portfolio);
        $this->upload('/api/vendor/profile/logo', ['image' => $this->img()], $this->makeUser('customer'))->assertForbidden();
    }

    public function test_customers_and_providers_manage_their_own_profile_picture(): void
    {
        $customer = $this->makeUser('customer');
        $url = $this->upload('/api/me/avatar', ['image' => $this->img()], $customer)->assertOk()->json('data.avatar_url');
        $path = $customer->fresh()->avatar;
        $this->assertStringStartsWith("avatars/{$customer->id}/", $path);
        $this->assertSame('/storage/'.$path, $url);
        $this->actingAs($customer)->getJson('/api/auth/me')->assertJsonPath('data.avatar_url', $url);
        $this->actingAs($customer)->deleteJson('/api/me/avatar')->assertOk()->assertJsonPath('data.avatar_url', null);
        Storage::disk('public')->assertMissing($path);

        // Providers use their own workspace routes; the customer routes are not theirs.
        $this->upload('/api/vendor/me/avatar', ['image' => $this->img()])->assertOk();
        $this->assertStringStartsWith("avatars/{$this->vendor->id}/", $this->vendor->fresh()->avatar);
        $this->upload('/api/me/avatar', ['image' => $this->img()])->assertForbidden();
        $this->upload('/api/vendor/me/avatar', ['image' => $this->img()], $customer)->assertForbidden();
    }

    public function test_the_provider_personal_profile_is_separate_from_the_business(): void
    {
        $this->actingAs($this->vendor)->putJson('/api/vendor/me/profile', ['name' => 'Lina H.', 'phone' => '+962 79 000 0000', 'business_name' => 'Hacked'])
            ->assertOk()->assertJsonPath('data.name', 'Lina H.');
        $fresh = $this->vendor->fresh();
        $this->assertSame('Lina H.', $fresh->name);
        $this->assertSame('Maison Lulu', $fresh->business_name); // business details are not touched here

        $this->actingAs($this->vendor)->putJson('/api/vendor/me/password', ['current_password' => 'wrong', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->actingAs($this->vendor)->putJson('/api/vendor/me/password', ['current_password' => 'Secret123', 'password' => 'NewSecret123', 'password_confirmation' => 'NewSecret123'])
            ->assertOk();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('NewSecret123', $this->vendor->fresh()->password));

        $this->actingAs($this->makeUser('customer'))->putJson('/api/vendor/me/profile', ['name' => 'X'])->assertForbidden();
    }
}
