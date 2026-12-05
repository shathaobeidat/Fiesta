<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Package bookings, approved 2026-12-04.
 *
 * A package discount is shared between the provider and Fiesta. The provider's part
 * is saved on the booking at the moment it is created, so later changes to the
 * package never change old bookings. Fiesta's part = discount_amount − provider_discount_amount
 * (already reflected in commission_amount).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('provider_discount_amount', 10, 3)->default(0)->after('discount_amount');
        });

        DB::statement('ALTER TABLE orders ADD CONSTRAINT chk_order_provider_discount CHECK (
            provider_discount_amount >= 0 AND provider_discount_amount <= discount_amount
        )');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT chk_order_provider_discount');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('provider_discount_amount');
        });
    }
};
