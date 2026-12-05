<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Current cart rows belong directly to a user (there is no carts table).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users');
            $table->enum('item_type', ['service', 'package']);
            $table->foreignId('service_id')->nullable()->constrained('services');
            $table->foreignId('package_id')->nullable()->constrained('packages');
            $table->integer('quantity')->default(1);
            $table->date('event_date');
            $table->integer('guest_count')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index('user_id');
        });
        DB::statement("ALTER TABLE cart_items
            ADD CONSTRAINT chk_cart_item_quantity CHECK (quantity > 0),
            ADD CONSTRAINT chk_cart_item_reference CHECK (
                (item_type = 'service' AND service_id IS NOT NULL AND package_id IS NULL)
                OR (item_type = 'package' AND package_id IS NOT NULL AND service_id IS NULL)
            ),
            ADD CONSTRAINT chk_cart_item_guest_count CHECK (guest_count IS NULL OR guest_count > 0)");
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_items');
    }
};
