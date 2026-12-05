<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the approved Fiesta fields to Laravel's default users table.
 * The vendor business profile lives on the user row (there is no vendors table).
 *
 * Additive only: the default Laravel columns (email_verified_at, remember_token)
 * are kept because the framework's authentication uses them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->after('email');
            $table->enum('role', ['customer', 'vendor', 'admin'])->default('customer')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->string('business_name')->nullable()->after('is_active');
            $table->text('business_description')->nullable()->after('business_name');
            $table->string('business_address', 500)->nullable()->after('business_description');
            $table->string('business_city', 100)->nullable()->after('business_address');
            $table->string('business_logo_url', 1000)->nullable()->after('business_city');
            $table->enum('vendor_approval_status', ['pending', 'approved', 'rejected'])->nullable()->after('business_logo_url');
            $table->softDeletes()->after('updated_at');

            $table->index(['role', 'is_active']);
            $table->index(['role', 'vendor_approval_status']);
        });

        // The schema builder has no CHECK constraint helper, so this one statement is SQL.
        DB::statement("ALTER TABLE users ADD CONSTRAINT chk_user_vendor_profile CHECK (
            (role = 'vendor' AND vendor_approval_status IS NOT NULL)
            OR (role <> 'vendor' AND vendor_approval_status IS NULL)
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT chk_user_vendor_profile');

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'is_active']);
            $table->dropIndex(['role', 'vendor_approval_status']);
            $table->dropSoftDeletes();
            $table->dropColumn([
                'phone', 'role', 'is_active', 'business_name', 'business_description',
                'business_address', 'business_city', 'business_logo_url', 'vendor_approval_status',
            ]);
        });
    }
};
