<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customers can save a provider to Favorites (e.g. from the AI Planner), approved 2026-12-04.
 * A favorite now targets exactly ONE of: a service, a package or a provider.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->foreignId('vendor_id')->nullable()->after('package_id')->constrained('users');
            $table->unique(['user_id', 'vendor_id']);
        });

        DB::statement('ALTER TABLE favorites DROP CONSTRAINT chk_favorite_target');
        DB::statement('ALTER TABLE favorites ADD CONSTRAINT chk_favorite_target CHECK (
            (service_id IS NOT NULL) + (package_id IS NOT NULL) + (vendor_id IS NOT NULL) = 1
        )');
    }

    public function down(): void
    {
        DB::table('favorites')->whereNotNull('vendor_id')->delete();

        DB::statement('ALTER TABLE favorites DROP CONSTRAINT chk_favorite_target');
        DB::statement('ALTER TABLE favorites ADD CONSTRAINT chk_favorite_target CHECK (
            (service_id IS NOT NULL AND package_id IS NULL)
            OR (service_id IS NULL AND package_id IS NOT NULL))');

        Schema::table('favorites', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'vendor_id']);
            $table->dropForeign(['vendor_id']);
            $table->dropColumn('vendor_id');
        });
    }
};
