<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The old sample orders, payments, carts, reviews and favorites have
 * inconsistent amounts (commission was not 12%) and use the old
 * "parent checkout order" structure. They are cleared before the
 * schema changes so the new constraints apply to clean data.
 *
 * Approved by the project owner on 2026-12-02.
 * A full backup of the database exists (fiesta.sql) before this runs.
 * This step cannot be reversed by `migrate:rollback`.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Children first, so foreign keys are never violated.
        DB::table('reviews')->delete();
        DB::table('financial_transactions')->delete();
        DB::table('order_items')->delete();
        DB::table('orders')->whereNotNull('parent_order_id')->delete();
        DB::table('orders')->delete();
        DB::table('cart_items')->delete();
        DB::table('favorites')->delete();
    }

    public function down(): void
    {
        // Deleted rows are restored from the SQL backup, not from code.
    }
};
