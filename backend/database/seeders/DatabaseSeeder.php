<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Production-safe default seeder: it creates nothing.
 *
 * - Create the first admin securely:   php artisan fiesta:create-admin
 * - Local sample data (development):   php artisan db:seed --class=DevelopmentSeeder
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Nothing to seed by default. See DatabaseSeeder.php for the admin and development options.');
    }
}
