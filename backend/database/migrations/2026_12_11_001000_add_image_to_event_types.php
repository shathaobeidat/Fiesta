<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Event type images (2026-12-11): the admin uploads them; the home page reads them from here
 * instead of a fixed list in the code. Like categories, the column is image_url and holds a
 * stored path (event-types/{id}/…), or a link for the photos the home page already showed,
 * so every occasion keeps its picture.
 */
return new class extends Migration
{
    /** The photos the home page used until now (by slug). */
    private const CURRENT = [
        'birthday' => '1531956531700-dc0ee0f1f9a5',
        'engagement' => '1515934751635-c81c6bc9a2d8',
        'graduation' => '1627556704290-2b1f5853ff78',
        'katb-kitab' => '1469371670807-013ccf25f16a',
        'private-celebration' => '1530103862676-de8c9debad1d',
        'baby-shower' => '1544126592-807ade215a0b',
    ];

    public function up(): void
    {
        Schema::table('event_types', function (Blueprint $table) {
            $table->string('image_url', 1000)->nullable()->after('description_ar');
        });

        foreach (self::CURRENT as $slug => $photo) {
            DB::table('event_types')->where('slug', $slug)->whereNull('image_url')
                ->update(['image_url' => 'https://images.unsplash.com/photo-'.$photo]);
        }
    }

    public function down(): void
    {
        Schema::table('event_types', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });
    }
};
