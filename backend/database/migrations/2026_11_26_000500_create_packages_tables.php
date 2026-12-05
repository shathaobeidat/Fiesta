<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * packages and package_items. Part of the approved schema; package management
 * and package orders are out of scope for this admin version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['fiesta', 'ai']);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users');
            $table->foreignId('customer_id')->nullable()->constrained('users')->comment('Set for an AI Planner option');
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('event_type_id')->nullable()->constrained('event_types');
            $table->date('event_date')->nullable();
            $table->integer('guest_count')->nullable();
            $table->decimal('budget', 10, 2)->nullable();
            $table->enum('level', ['basic', 'medium', 'premium'])->nullable();
            $table->decimal('price', 10, 2);
            $table->json('available_dates')->nullable();
            $table->json('planner_details')->nullable();
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['type', 'is_active']);
            $table->index(['customer_id', 'created_at']);
        });
        DB::statement("ALTER TABLE packages
            ADD CONSTRAINT chk_package_price CHECK (price >= 0),
            ADD CONSTRAINT chk_package_guest_count CHECK (guest_count IS NULL OR guest_count > 0),
            ADD CONSTRAINT chk_package_budget CHECK (budget IS NULL OR budget >= 0),
            ADD CONSTRAINT chk_package_type_fields CHECK (
                (type = 'fiesta' AND customer_id IS NULL AND level IS NULL)
                OR (type = 'ai' AND customer_id IS NOT NULL AND level IS NOT NULL)
            )");

        Schema::create('package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained('packages');
            $table->foreignId('service_id')->constrained('services');
            $table->integer('quantity');
            $table->decimal('agreed_price', 10, 2);
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['package_id', 'service_id']);
            $table->index('service_id');
        });
        DB::statement('ALTER TABLE package_items
            ADD CONSTRAINT chk_package_item_quantity CHECK (quantity > 0),
            ADD CONSTRAINT chk_package_item_price CHECK (agreed_price >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('package_items');
        Schema::dropIfExists('packages');
    }
};
