<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The service's own delivery fee is removed (decided 2026-12-11): delivery is only the provider's
 * fee for the customer's area. Bookings keep the delivery fee they paid (orders.delivery_fee).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('services', 'delivery_fee')) {
            return;
        }
        DB::statement('ALTER TABLE services DROP CONSTRAINT chk_service_delivery_fee');
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('delivery_fee');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->decimal('delivery_fee', 10, 3)->default(0)->after('price');
        });
        DB::statement('ALTER TABLE services ADD CONSTRAINT chk_service_delivery_fee CHECK (delivery_fee >= 0)');
    }
};
