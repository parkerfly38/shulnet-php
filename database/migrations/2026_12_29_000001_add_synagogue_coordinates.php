<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** The synagogue's coordinates, for zmanim. Blank until the office enters them, and zmanim stay hidden until then. */
return new class extends Migration
{
    private const SETTINGS = [
        'site_latitude' => 'Latitude of the synagogue in decimal degrees, for zmanim',
        'site_longitude' => 'Longitude of the synagogue in decimal degrees (negative in the Americas), for zmanim',
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $key => $description) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => '',
                    'group' => 'jewish_calendar',
                    'type' => 'text',
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            Cache::forget("setting_{$key}");
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
    }
};
