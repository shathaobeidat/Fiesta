<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ServiceImage;
use App\Services\Media\ImageStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BooksServices;
use Tests\TestCase;

/** fiesta:import-image-links copies older image links into local storage (2026-12-11). */
class ImportImageLinksTest extends TestCase
{
    use BooksServices;
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpBooking();
        Storage::fake(ImageStore::DISK);
    }

    protected function tearDown(): void
    {
        $this->tearDownBooking();
        parent::tearDown();
    }

    public function test_links_become_stored_files_and_failures_stay_as_links(): void
    {
        Http::fake([
            'images.unsplash.com/photo-ok*' => Http::response(base64_decode(self::PNG), 200, ['Content-Type' => 'image/png']),
            'images.unsplash.com/photo-html*' => Http::response('<html>nope</html>', 200, ['Content-Type' => 'text/html']),
            '*' => Http::response('', 404),
        ]);

        $service = $this->makeService();
        $ok = ServiceImage::create(['service_id' => $service->id, 'path' => 'https://images.unsplash.com/photo-ok-1', 'is_primary' => true]);
        $bad = ServiceImage::create(['service_id' => $service->id, 'path' => 'https://images.unsplash.com/photo-html-1', 'sort_order' => 1]);
        $other = ServiceImage::create(['service_id' => $service->id, 'path' => 'https://example.com/photo.jpg', 'sort_order' => 2]);
        $this->vendor->forceFill(['portfolio' => ['https://images.unsplash.com/photo-ok-1', 'https://images.unsplash.com/photo-ok-2']])->save();
        $this->category->forceFill(['image_url' => 'https://images.unsplash.com/photo-ok-3'])->save();

        $this->artisan('fiesta:import-image-links --dry-run')->assertSuccessful();
        $this->assertSame('https://images.unsplash.com/photo-ok-1', $ok->fresh()->path); // dry run changes nothing

        $this->artisan('fiesta:import-image-links')->assertSuccessful();

        $path = $ok->fresh()->path;
        $this->assertStringStartsWith("services/{$service->id}/", $path);
        Storage::disk('public')->assertExists($path);
        $this->assertSame('https://images.unsplash.com/photo-html-1', $bad->fresh()->path); // not an image: kept as a link
        $this->assertSame('https://example.com/photo.jpg', $other->fresh()->path);          // host not allowed: kept

        $portfolio = $this->vendor->fresh()->portfolio;
        $this->assertCount(2, $portfolio);
        foreach ($portfolio as $p) {
            $this->assertStringStartsWith("providers/{$this->vendor->id}/portfolio/", $p);
        }
        $category = Category::find($this->category->id);
        $this->assertSame('/storage/'.$category->getRawOriginal('image_url'), $category->image_url);
        $this->getJson("/api/providers/{$this->vendor->id}")->assertJsonPath('data.portfolio.0', '/storage/'.$portfolio[0]);

        // Running it again finds nothing new to copy.
        $before = count(Storage::disk('public')->allFiles());
        $this->artisan('fiesta:import-image-links')->assertSuccessful();
        $this->assertSame($before, count(Storage::disk('public')->allFiles()));
    }
}
