<?php

namespace Database\Seeders;

use App\Console\Commands\MarketplaceImages;
use App\Services\Media\ImageStore;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * php artisan db:seed --class=MarketplaceSeeder
 *
 * Fills Fiesta with its marketplace catalogue (2026-12-12): the six categories, the five occasions,
 * six approved providers in Amman (one per category) and their services, all from
 * database/seeders/data/marketplace.php. Photos come from `php artisan fiesta:marketplace-images`;
 * only images already stored are linked, so run the seeder again after more images arrive.
 *
 * Safe to run again: records are matched by slug, e-mail or provider + service name and updated in
 * place, never duplicated. Existing passwords are never changed. A password is generated only when
 * a provider account is created, and written to storage/app/private/marketplace-accounts.txt
 * (outside git). Creates no customers, bookings, payments or reviews; other users are untouched.
 */
class MarketplaceSeeder extends Seeder
{
    private const ACCOUNTS_FILE = 'marketplace-accounts.txt';

    private array $images = [];

    public function run(): void
    {
        $data = require __DIR__.'/data/marketplace.php';
        $manifest = database_path('seeders/data/marketplace-images.json');
        $this->images = is_file($manifest) ? (json_decode((string) file_get_contents($manifest), true)['images'] ?? []) : [];
        $now = now();
        $json = fn ($v) => $v === null ? null : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        DB::transaction(function () use ($data, $now, $json) {
            $categoryIds = [];
            foreach ($data['categories'] as $slug => [$name, $nameAr, $desc, $descAr, $sort]) {
                $categoryIds[$slug] = $this->upsert('categories', ['slug' => $slug], [
                    'name' => $name, 'name_ar' => $nameAr, 'description' => $desc, 'description_ar' => $descAr,
                    'sort_order' => $sort, 'is_active' => true, 'deleted_at' => null,
                ] + $this->image('image_url', "categories/{$slug}.webp"), $now);
            }

            $eventIds = [];
            foreach ($data['event_types'] as $slug => [$name, $nameAr, $desc, $descAr]) {
                $eventIds[$slug] = $this->upsert('event_types', ['slug' => $slug], [
                    'name' => $name, 'name_ar' => $nameAr, 'description' => $desc, 'description_ar' => $descAr,
                    'is_active' => true, 'deleted_at' => null,
                ] + $this->image('image_url', "event-types/{$slug}.webp"), $now);
            }

            $vendorIds = [];
            $newAccounts = [];
            foreach ($data['providers'] as $category => $p) {
                $covers = [];
                foreach ($data['services'] as $s) {
                    $cover = MarketplaceImages::servicePaths($s)[0];
                    if ($s[0] === $category && $this->has($cover) && count($covers) < 4) {
                        $covers[] = $cover;
                    }
                }
                $profile = [
                    'name' => $p['name'], 'phone' => $p['phone'], 'role' => 'vendor', 'is_active' => true,
                    'vendor_approval_status' => 'approved', 'deleted_at' => null,
                    'business_name' => $p['business_name'], 'business_name_ar' => $p['business_name_ar'],
                    'business_description' => $p['description'], 'business_description_ar' => $p['description_ar'],
                    'business_address' => $p['address'], 'business_city' => $p['city'],
                    'delivery_zones' => $json(array_map(fn ($z) => ['area' => $z[0], 'area_ar' => $z[1], 'fee' => $z[2]], $p['zones'])),
                    'portfolio' => $covers ? $json($covers) : null,
                ] + $this->image('business_logo', "providers/{$category}/logo.webp");

                $existing = DB::table('users')->where('email', $p['email'])->first();
                if ($existing && $existing->role !== 'vendor') {
                    throw new \RuntimeException("{$p['email']} already belongs to a {$existing->role} account.");
                }
                if ($existing) {
                    DB::table('users')->where('id', $existing->id)->update($profile + ['updated_at' => $now]);
                    $vendorIds[$category] = $existing->id;
                } else {
                    $password = Str::password(14, symbols: false);
                    $vendorIds[$category] = DB::table('users')->insertGetId($profile + [
                        'email' => $p['email'], 'password' => Hash::make($password), 'email_verified_at' => $now,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $newAccounts[$p['email']] = [$p['business_name'], $category, $password];
                }
            }

            foreach ($data['services'] as $s) {
                [$category, , $name, $nameAr, $desc, $descAr, $events, $method, $price, $min, $max, $notice, $daily, $weekly, , $options, $inclusions, $specs, $choices] = $s;
                $images = array_values(array_filter(MarketplaceImages::servicePaths($s), fn ($p) => $this->has($p)));
                $serviceId = $this->upsert('services', ['vendor_id' => $vendorIds[$category], 'name' => $name], [
                    'category_id' => $categoryIds[$category], 'name_ar' => $nameAr,
                    'description' => $desc, 'description_ar' => $descAr,
                    'price' => $price, 'pricing_method' => $method,
                    'options' => $options ? $json($options) : null,
                    'inclusions' => $json($inclusions), 'specifications' => $json($specs),
                    'choice_groups' => $choices ? $json($choices) : null,
                    'images' => $images ? $json($images) : null,
                    'min_quantity' => $min, 'max_quantity' => $max, 'advance_notice_days' => $notice,
                    'daily_limit' => $daily, 'weekly_limit' => $weekly,
                    'is_active' => true, 'deleted_at' => null,
                ], $now);

                $wanted = array_map(fn ($e) => $eventIds[$e], $events);
                DB::table('service_event_types')->where('service_id', $serviceId)->whereNotIn('event_type_id', $wanted)->delete();
                foreach ($wanted as $eventId) {
                    $this->upsert('service_event_types', ['service_id' => $serviceId, 'event_type_id' => $eventId], ['deleted_at' => null], $now);
                }
            }

            $this->writeAccounts($data, $newAccounts);
        });

        $stats = sprintf('%d categories, %d occasions, %d providers, %d services, %d service photos linked.',
            count($data['categories']), count($data['event_types']), count($data['providers']), count($data['services']),
            count(array_filter(array_keys($this->images), fn ($p) => str_starts_with($p, 'services/') && $this->has($p))));
        $this->command?->info($stats);
        $this->command?->info('Provider accounts: storage/app/private/'.self::ACCOUNTS_FILE);
    }

    /** Update the row matching $keys (including soft-deleted ones) or insert it; returns its id. */
    private function upsert(string $table, array $keys, array $values, $now): int
    {
        $id = DB::table($table)->where($keys)->value('id');
        if ($id) {
            DB::table($table)->where('id', $id)->update($values + ['updated_at' => $now]);

            return $id;
        }

        return DB::table($table)->insertGetId($keys + $values + ['created_at' => $now, 'updated_at' => $now]);
    }

    private function has(string $path): bool
    {
        return isset($this->images[$path]) && ImageStore::disk()->exists($path);
    }

    /** The column set to the stored image, or nothing (an existing image stays) when it isn't there yet. */
    private function image(string $column, string $path): array
    {
        return $this->has($path) ? [$column => $path] : [];
    }

    /** Keeps earlier passwords in the file; a password is only known when the account is created. */
    private function writeAccounts(array $data, array $newAccounts): void
    {
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $known = [];
        if ($disk->exists(self::ACCOUNTS_FILE)) {
            foreach (explode("\n", (string) $disk->get(self::ACCOUNTS_FILE)) as $line) {
                if (preg_match('/^Email:\s+(\S+)\s+Password:\s+(\S+)/', trim($line), $m)) {
                    $known[$m[1]] = $m[2];
                }
            }
        }

        $lines = [
            'Fiesta — marketplace provider accounts (development only)',
            'Generated by MarketplaceSeeder. Do not commit or share. Sign in at /login.',
            str_repeat('=', 64),
            '',
        ];
        foreach ($data['providers'] as $category => $p) {
            $password = $newAccounts[$p['email']][2] ?? $known[$p['email']] ?? '(unchanged — set before this file existed)';
            $lines[] = "{$p['business_name']} — {$data['categories'][$category][0]}";
            $lines[] = "  Email:    {$p['email']}    Password: {$password}";
            $lines[] = '';
        }
        // The parser above reads "Email: x Password: y" from one line.
        $lines = array_map(fn ($l) => preg_replace('/^  Email:\s+(\S+)\s+Password:/', 'Email: $1    Password:', $l), $lines);
        $disk->put(self::ACCOUNTS_FILE, implode("\n", $lines));
    }
}
