<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('name_ar', 150)->nullable()->after('name');
            $table->string('slug', 170)->nullable()->unique()->after('name_ar');
            $table->text('description_ar')->nullable()->after('description');
            $table->string('image_url', 1000)->nullable()->after('description_ar');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('image_url');
        });

        Schema::table('event_types', function (Blueprint $table) {
            $table->string('name_ar', 150)->nullable()->after('name');
            $table->string('slug', 170)->nullable()->unique()->after('name_ar');
            $table->text('description_ar')->nullable()->after('description');
        });

        // Give existing rows a URL-friendly slug (e.g. "Catering" -> "catering").
        foreach (['categories', 'event_types'] as $tableName) {
            DB::table($tableName)->orderBy('id')->get(['id', 'name'])->each(
                fn ($row) => DB::table($tableName)->where('id', $row->id)->update(['slug' => Str::slug($row->name)])
            );
        }
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['name_ar', 'slug', 'description_ar', 'image_url', 'sort_order']);
        });

        Schema::table('event_types', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn(['name_ar', 'slug', 'description_ar']);
        });
    }
};
