<?php

namespace App\Console\Commands;

use App\Services\Media\ImageStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * php artisan fiesta:import-image-links [--dry-run]
 *
 * Copies images that are still external links (the sample photos from before uploads existed)
 * into Fiesta's own storage, so every image is a local file (2026-12-11). Each record then
 * points to the stored path, in the folder for its purpose:
 *   service photos → services/{id} · portfolios → providers/{id}/portfolio
 *   logos → providers/{id}/logo · categories → categories/{id} · packages → packages/{id}
 *   event types → event-types/{id}
 *
 * Safe to run again: only links are touched. Only https links from the allowed hosts are
 * downloaded, each must really be an image (JPG/PNG/WebP, at most 8 MB). A link that can't be
 * downloaded is left as it is (it keeps showing) and is listed at the end.
 */
class ImportImageLinks extends Command
{
    protected $signature = 'fiesta:import-image-links {--dry-run : List what would be copied without downloading}';

    protected $description = 'Copy images that are still external links into local storage';

    private const HOSTS = ['images.unsplash.com'];
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** @var array<string, string> "folder|link" => stored path (one download per link and folder) */
    private array $done = [];

    /** @var array<string> */
    private array $failed = [];

    private int $copied = 0;

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        foreach (DB::table('services')->where('images', 'like', '%http%')->get(['id', 'images']) as $row) {
            $list = json_decode((string) $row->images, true) ?: [];
            foreach ($list as $i => $item) {
                $this->replace($dry, $item, "services/{$row->id}", function ($p) use (&$list, $i) {
                    $list[$i] = $p;
                });
            }
            if (! $dry) {
                DB::table('services')->where('id', $row->id)->update(['images' => json_encode(array_values($list))]);
            }
        }
        foreach (['categories', 'packages', 'event_types'] as $table) {
            foreach (DB::table($table)->where('image_url', 'like', 'http%')->get(['id', 'image_url']) as $row) {
                $this->replace($dry, $row->image_url, str_replace('_', '-', $table)."/{$row->id}", fn ($p) => DB::table($table)->where('id', $row->id)->update(['image_url' => $p]));
            }
        }
        foreach (DB::table('users')->where('business_logo', 'like', 'http%')->get(['id', 'business_logo']) as $row) {
            $this->replace($dry, $row->business_logo, "providers/{$row->id}/logo", fn ($p) => DB::table('users')->where('id', $row->id)->update(['business_logo' => $p]));
        }
        foreach (DB::table('users')->where('portfolio', 'like', '%http%')->get(['id', 'portfolio']) as $row) {
            $list = json_decode((string) $row->portfolio, true) ?: [];
            foreach ($list as $i => $item) {
                $this->replace($dry, $item, "providers/{$row->id}/portfolio", function ($p) use (&$list, $i) {
                    $list[$i] = $p;
                });
            }
            if (! $dry) {
                DB::table('users')->where('id', $row->id)->update(['portfolio' => json_encode(array_values($list))]);
            }
        }

        $this->info(($dry ? 'Would copy ' : 'Copied ').$this->copied.' image(s).');
        foreach (array_unique($this->failed) as $line) {
            $this->warn('Kept as a link: '.$line);
        }

        return self::SUCCESS;
    }

    private function replace(bool $dry, ?string $link, string $folder, callable $save): void
    {
        if (! is_string($link) || ! preg_match('#^https://#i', $link)) {
            return; // already a stored file (or not a link)
        }
        if (! in_array(parse_url($link, PHP_URL_HOST), self::HOSTS, true)) {
            $this->failed[] = "{$link} (host not allowed)";

            return;
        }
        if ($dry) {
            $this->line("{$folder} ← {$link}");
            $this->copied++;

            return;
        }

        $key = $folder.'|'.$link;
        if (! isset($this->done[$key])) {
            $path = $this->download($link, $folder);
            if ($path === null) {
                return;
            }
            $this->done[$key] = $path;
            $this->copied++;
        }
        $save($this->done[$key]);
    }

    private function download(string $link, string $folder): ?string
    {
        try {
            // Unsplash serves a resized copy when asked; a large web size is plenty for Fiesta.
            $url = str_contains($link, 'images.unsplash.com') && ! str_contains($link, 'w=')
                ? $link.(str_contains($link, '?') ? '&' : '?').'w=1600&q=80&fm=jpg&fit=max'
                : $link;
            $response = Http::timeout(30)->retry(2, 500, throw: false)->get($url);
            $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
            $body = $response->body();

            if (! $response->successful() || ! isset(self::EXT[$type]) || strlen($body) === 0 || strlen($body) > self::MAX_BYTES) {
                $this->failed[] = "{$link} (HTTP {$response->status()}, {$type})";

                return null;
            }
            // Must really be an image, whatever the header says.
            if (@getimagesizefromstring($body) === false) {
                $this->failed[] = "{$link} (not an image)";

                return null;
            }

            $path = trim($folder, '/').'/'.Str::random(40).'.'.self::EXT[$type];
            ImageStore::disk()->put($path, $body);

            return $path;
        } catch (Throwable $e) {
            $this->failed[] = "{$link} ({$e->getMessage()})";

            return null;
        }
    }
}
