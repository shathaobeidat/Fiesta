<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Production-safe default seeder: it creates nothing.
 *
 * - Create the first admin securely:   php artisan fiesta:create-admin
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Nothing to seed by default. Create the first admin with: php artisan fiesta:create-admin');
    }
}
