<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provider portfolio (photos of past work), approved 2026-12-04.
 * For now a list of image URLs: ["https://images.unsplash.com/photo-..."].
 * Uploading photos comes later with the provider dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('portfolio')->nullable()->after('delivery_zones');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('portfolio');
        });
    }
};
