<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fulfilment statuses (approved 2026-12-11): active → prepare → ready → delivered, or cancelled.
 *
 *   confirmed → active     (paid, waiting to be prepared: the provider's "Pending to prepare")
 *   preparing → prepare    (the provider started: the provider's "Active booking")
 *   ready     → ready
 *   completed → delivered
 *   cancelled → cancelled
 *
 * The stage timestamps follow the same names (confirmed_at → active_at, preparing_at → prepare_at,
 * completed_at → delivered_at). Every value is kept; payment and refund statuses are unchanged.
 */
return new class extends Migration
{
    private const UP = ['confirmed' => 'active', 'preparing' => 'prepare', 'completed' => 'delivered'];

    public function up(): void
    {
        DB::statement("ALTER TABLE orders MODIFY status ENUM('confirmed','preparing','ready','completed','cancelled','active','prepare','delivered') NOT NULL DEFAULT 'active'");
        foreach (self::UP as $old => $new) {
            DB::table('orders')->where('status', $old)->update(['status' => $new]);
        }
        DB::statement("ALTER TABLE orders MODIFY status ENUM('active','prepare','ready','delivered','cancelled') NOT NULL DEFAULT 'active'");

        DB::statement('ALTER TABLE orders RENAME COLUMN confirmed_at TO active_at');
        DB::statement('ALTER TABLE orders RENAME COLUMN preparing_at TO prepare_at');
        DB::statement('ALTER TABLE orders RENAME COLUMN completed_at TO delivered_at');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders RENAME COLUMN active_at TO confirmed_at');
        DB::statement('ALTER TABLE orders RENAME COLUMN prepare_at TO preparing_at');
        DB::statement('ALTER TABLE orders RENAME COLUMN delivered_at TO completed_at');

        DB::statement("ALTER TABLE orders MODIFY status ENUM('confirmed','preparing','ready','completed','cancelled','active','prepare','delivered') NOT NULL DEFAULT 'confirmed'");
        foreach (self::UP as $old => $new) {
            DB::table('orders')->where('status', $new)->update(['status' => $old]);
        }
        DB::statement("ALTER TABLE orders MODIFY status ENUM('confirmed','preparing','ready','completed','cancelled') NOT NULL DEFAULT 'confirmed'");
    }
};
