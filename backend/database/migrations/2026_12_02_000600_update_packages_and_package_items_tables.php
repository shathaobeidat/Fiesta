<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table) {
            $table->string('name_ar')->nullable()->after('name');
            $table->text('description_ar')->nullable()->after('description');
            $table->string('image_url', 1000)->nullable()->after('description_ar');

            $table->decimal('budget', 10, 3)->nullable()->change();
            $table->decimal('price', 10, 3)->change();
        });

        Schema::table('package_items', function (Blueprint $table) {
            // The genuine service price when it was added, so the discount is transparent.
            $table->decimal('original_price', 10, 3)->nullable()->after('quantity');
            // Percentage of the discount carried by the provider (the rest is carried by Fiesta).
            $table->decimal('provider_discount_share', 5, 2)->default(0)->after('agreed_price');

            $table->decimal('agreed_price', 10, 3)->change();
        });
    }

    public function down(): void
    {
        Schema::table('package_items', function (Blueprint $table) {
            $table->decimal('agreed_price', 10, 2)->change();
            $table->dropColumn(['original_price', 'provider_discount_share']);
        });

        Schema::table('packages', function (Blueprint $table) {
            $table->decimal('price', 10, 2)->change();
            $table->decimal('budget', 10, 2)->nullable()->change();
            $table->dropColumn(['name_ar', 'description_ar', 'image_url']);
        });
    }
};
