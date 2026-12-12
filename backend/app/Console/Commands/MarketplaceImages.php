<?php

namespace App\Console\Commands;

use App\Services\Media\ImageStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * php artisan fiesta:marketplace-images [--status]
 *
 * Downloads the photos for the marketplace catalogue (database/seeders/data/marketplace.php)
 * from Unsplash into local storage as WebP (2026-12-12):
 *   services/{category}/{event or all-occasions}/{service}/cover.webp, gallery-01.webp, …
 *   categories/{slug}.webp · event-types/{slug}.webp · providers/{category}/logo.webp
 *
 * The Unsplash API allows 50 requests an hour for a demo app, and both searches and the required
 * download tracking count. The command therefore remembers everything in a manifest
 * (database/seeders/data/marketplace-images.json): each search runs once, each photo is tracked
 * and downloaded once, and when the hourly quota is used up it stops and can simply be run again
 * later. Covers (and category, occasion and logo images) come first, then the gallery photos.
 *
 * A photo that doesn't fit its service can be swapped: --replace=services/…/cover.webp removes it,
 * remembers it as rejected and downloads the next result for the same search.
 *
 * Sources and licence of every photo are written to database/seeders/data/IMAGE_SOURCES.md.
 * Needs UNSPLASH_ACCESS_KEY in .env.
 */
class MarketplaceImages extends Command
{
    protected $signature = 'fiesta:marketplace-images {--status : Show progress without calling Unsplash}
        {--replace=* : Stored image path(s) whose photo does not fit: it is removed and the next search result is used}';

    protected $description = 'Download the marketplace catalogue photos from Unsplash (resumable)';

    private const API = 'https://api.unsplash.com';
    private const KEEP_IN_RESERVE = 1;

    private array $manifest;
    private string $manifestFile;
    private ?int $remaining = null;

    public function handle(): int
    {
        $data = require database_path('seeders/data/marketplace.php');
        $this->manifestFile = database_path('seeders/data/marketplace-images.json');
        $this->manifest = is_file($this->manifestFile)
            ? json_decode((string) file_get_contents($this->manifestFile), true)
            : ['searches' => [], 'images' => []];

        $this->manifest['rejected'] ??= [];
        foreach ((array) $this->option('replace') as $path) {
            if (isset($this->manifest['images'][$path])) {
                $this->manifest['rejected'][] = $this->manifest['images'][$path]['id'];
                unset($this->manifest['images'][$path]);
                ImageStore::disk()->delete($path);
                $this->line("Rejected {$path}");
            }
        }
        $this->save();

        $slots = $this->slots($data);
        $done = fn () => count(array_filter($slots, fn ($s) => $this->stored($s['path'])));

        if ($this->option('status')) {
            $this->info($done().' of '.count($slots).' images stored.');

            return self::SUCCESS;
        }

        $key = (string) env('UNSPLASH_ACCESS_KEY');
        if ($key === '') {
            $this->error('UNSPLASH_ACCESS_KEY is missing from .env.');

            return self::FAILURE;
        }

        $new = 0;
        foreach ($slots as $slot) {
            if ($this->stored($slot['path'])) {
                continue;
            }
            if ($this->remaining !== null && $this->remaining <= self::KEEP_IN_RESERVE + 1) {
                $this->warn('Hourly Unsplash quota used up — run the command again in an hour to continue.');
                break;
            }
            try {
                if ($this->fill($key, $data['queries'][$slot['query']], $slot)) {
                    $new++;
                    $this->line("✓ {$slot['path']}");
                }
            } catch (Throwable $e) {
                $this->warn("✗ {$slot['path']}: ".$e->getMessage());
                if (str_contains($e->getMessage(), 'Rate Limit')) {
                    break;
                }
            }
            $this->save();
        }

        $this->save();
        $this->writeSources();
        $this->info("{$new} new image(s). ".$done().' of '.count($slots).' stored.');

        return self::SUCCESS;
    }

    /** Every image the catalogue needs, most important first. */
    private function slots(array $data): array
    {
        $first = [];
        $later = [];
        foreach ($data['categories'] as $slug => $c) {
            $first[] = ['path' => "categories/{$slug}.webp", 'query' => $c[5], 'size' => 'wide'];
        }
        foreach ($data['event_types'] as $slug => $e) {
            $first[] = ['path' => "event-types/{$slug}.webp", 'query' => $e[4], 'size' => 'wide'];
        }
        foreach ($data['providers'] as $category => $p) {
            $first[] = ['path' => "providers/{$category}/logo.webp", 'query' => $p['logo'], 'size' => 'square'];
        }
        foreach ($data['services'] as $s) {
            foreach (self::servicePaths($s) as $i => $path) {
                $slot = ['path' => $path, 'query' => $s[14][0], 'size' => 'wide'];
                $i === 0 ? $first[] = $slot : $later[$i][] = $slot;
            }
        }
        ksort($later);

        return array_merge($first, ...array_values($later));
    }

    /** Stored paths of a service's photos (cover first). Shared with MarketplaceSeeder. */
    public static function servicePaths(array $s): array
    {
        $folder = count($s[6]) === 1 ? $s[6][0] : 'all-occasions';
        $base = "services/{$s[0]}/{$folder}/{$s[1]}";
        $paths = ["{$base}/cover.webp"];
        for ($i = 1; $i < $s[14][1]; $i++) {
            $paths[] = sprintf('%s/gallery-%02d.webp', $base, $i);
        }

        return $paths;
    }

    private function stored(string $path): bool
    {
        return isset($this->manifest['images'][$path]) && ImageStore::disk()->exists($path);
    }

    private function fill(string $key, string $query, array $slot): bool
    {
        $photo = $this->pick($key, $query);
        if ($photo === null) {
            $this->warn("No unused photo left for “{$query}”.");

            return false;
        }

        // Unsplash asks apps to report each download (it counts towards the hourly quota).
        $this->api($key, $photo['download_location']);

        $params = $slot['size'] === 'square'
            ? 'fm=webp&w=480&h=480&fit=crop&crop=entropy&q=80'
            : 'fm=webp&w=1600&h=1067&fit=crop&crop=entropy&q=75';
        $res = Http::timeout(60)->retry(2, 1000, throw: false)->get($photo['raw'].(str_contains($photo['raw'], '?') ? '&' : '?').$params);
        $body = $res->body();
        if (! $res->successful() || ! str_contains((string) $res->header('Content-Type'), 'image/webp') || @getimagesizefromstring($body) === false) {
            throw new \RuntimeException('download failed ('.$res->status().')');
        }

        ImageStore::disk()->put($slot['path'], $body);
        $this->manifest['images'][$slot['path']] = [
            'id' => $photo['id'],
            'query' => $query,
            'description' => $photo['alt'],
            'photographer' => $photo['name'],
            'photographer_url' => $photo['profile'],
            'photo_url' => $photo['page'],
            'licence' => 'Unsplash License (https://unsplash.com/license)',
            'downloaded_at' => now()->toDateString(),
        ];

        return true;
    }

    /** The next search result for this query that no other image uses yet (one search per query). */
    private function pick(string $key, string $query): ?array
    {
        if (! isset($this->manifest['searches'][$query])) {
            $json = $this->api($key, self::API.'/search/photos?'.http_build_query([
                'query' => $query, 'per_page' => 30, 'orientation' => 'landscape', 'content_filter' => 'high',
            ]));
            $this->manifest['searches'][$query] = array_map(fn ($p) => [
                'id' => $p['id'],
                'raw' => $p['urls']['raw'],
                'alt' => $p['alt_description'] ?? $p['description'] ?? '',
                'name' => $p['user']['name'] ?? '',
                'profile' => $p['user']['links']['html'] ?? '',
                'page' => $p['links']['html'],
                'download_location' => $p['links']['download_location'],
            ], $json['results'] ?? []);
            $this->save();
        }

        $used = array_merge(array_column($this->manifest['images'], 'id'), $this->manifest['rejected'] ?? []);
        foreach ($this->manifest['searches'][$query] as $photo) {
            if (! in_array($photo['id'], $used, true)) {
                return $photo;
            }
        }

        return null;
    }

    private function api(string $key, string $url): array
    {
        $res = Http::timeout(30)->withHeaders(['Authorization' => "Client-ID {$key}", 'Accept-Version' => 'v1'])->get($url);
        if ($res->header('X-Ratelimit-Remaining') !== '') {
            $this->remaining = (int) $res->header('X-Ratelimit-Remaining');
        }
        if ($res->status() === 403 || $res->status() === 429) {
            $this->remaining = 0;
            throw new \RuntimeException('Rate Limit Exceeded');
        }
        if (! $res->successful()) {
            throw new \RuntimeException('Unsplash API error '.$res->status());
        }

        return $res->json() ?? [];
    }

    private function save(): void
    {
        ksort($this->manifest['images']);
        file_put_contents($this->manifestFile, json_encode($this->manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    private function writeSources(): void
    {
        $lines = [
            '# Marketplace image sources',
            '',
            'Every catalogue photo was downloaded from [Unsplash](https://unsplash.com) by `php artisan fiesta:marketplace-images`',
            'and stored locally as WebP under `storage/app/public/`. Licence: [Unsplash License](https://unsplash.com/license) —',
            'free to use, commercial use allowed, no permission needed (attribution appreciated). Photos may not be sold',
            'unaltered or used to build a competing photo service.',
            '',
            '| Stored file | Photographer | Unsplash photo |',
            '|---|---|---|',
        ];
        foreach ($this->manifest['images'] as $path => $img) {
            $lines[] = "| `{$path}` | [{$img['photographer']}]({$img['photographer_url']}) | {$img['photo_url']} |";
        }
        file_put_contents(database_path('seeders/data/IMAGE_SOURCES.md'), implode("\n", $lines)."\n");
    }
}
