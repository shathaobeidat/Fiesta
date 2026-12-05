<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Approved 2026-12-04: a service is added to the bag from its details page WITHOUT a date or time.
 * The event date, time, area and address are chosen once at Checkout.
 *
 *  - event_date becomes optional for service lines. Package lines still need it
 *    (their date is chosen in the AI Planner or on the package page).
 *  - choices: what the customer chose on the details page, e.g. {"flavor": "vanilla", "size": "large"}.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            $table->date('event_date')->nullable()->change();
            $table->json('choices')->nullable()->after('options');
        });

        DB::statement("ALTER TABLE cart_items ADD CONSTRAINT chk_cart_item_package_date CHECK (
            item_type = 'service' OR event_date IS NOT NULL
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE cart_items DROP CONSTRAINT chk_cart_item_package_date');
        // Lines without a date cannot exist in the old shape.
        DB::table('cart_items')->whereNull('event_date')->delete();

        Schema::table('cart_items', function (Blueprint $table) {
            $table->dropColumn('choices');
            $table->date('event_date')->nullable(false)->change();
        });
    }
};
