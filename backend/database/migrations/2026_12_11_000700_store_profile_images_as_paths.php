<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Images are uploaded files (2026-12-11), stored as relative paths on the public disk:
 *  - users.business_logo_url → users.business_logo (a path; existing https links are kept as
 *    they are, so no logo disappears)
 *  - users.portfolio stays a JSON list, now of paths (existing links are kept)
 *  - users.avatar: the personal profile picture (customers and providers)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('business_logo_url', 'business_logo');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('avatar', 1000)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('avatar');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('business_logo', 'business_logo_url');
        });
    }
};
