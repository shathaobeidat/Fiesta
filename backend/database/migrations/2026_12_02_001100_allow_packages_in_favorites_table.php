<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A favorite is either a service or a package: exactly one of the two is set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('favorites', function (Blueprint $table) {
            $table->unsignedBigInteger('service_id')->nullable()->change();
            $table->foreignId('package_id')->nullable()->after('service_id')->constrained('packages');
            $table->unique(['user_id', 'package_id']);
        });

        DB::statement('ALTER TABLE favorites ADD CONSTRAINT chk_favorite_target CHECK (
            (service_id IS NOT NULL AND package_id IS NULL)
            OR (service_id IS NULL AND package_id IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE favorites DROP CONSTRAINT chk_favorite_target');
        DB::table('favorites')->whereNull('service_id')->delete();

        Schema::table('favorites', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'package_id']);
            $table->dropConstrainedForeignId('package_id');
            $table->unsignedBigInteger('service_id')->nullable(false)->change();
        });
    }
};
