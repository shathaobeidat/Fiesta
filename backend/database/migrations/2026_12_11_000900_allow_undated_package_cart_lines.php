<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-click packages (approved 2026-12-11): a package can wait in the bag without a date, like
 * a service; its date, time and area come from Checkout. Only the check that forced a date on
 * package lines is dropped; columns and data are unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE cart_items DROP CONSTRAINT chk_cart_item_package_date');
    }

    public function down(): void
    {
        // The old rule can't hold undated package lines: those are removed from the bag first.
        DB::table('cart_items')->where('item_type', 'package')->whereNull('event_date')->delete();
        DB::statement("ALTER TABLE cart_items ADD CONSTRAINT chk_cart_item_package_date CHECK (
            item_type = 'service' OR event_date IS NOT NULL
        )");
    }
};
