<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Settings for the public website (published HTML Publisher pages served without login).
 * Both start blank: pages are served at /{slug} and "/" keeps the welcome screen.
 */
return new class extends Migration
{
    private const SETTINGS = [
        'website_home_page' => ['type' => 'select', 'description' => 'Published page shown at the website home address (blank keeps the welcome screen)'],
        'website_path_prefix' => ['type' => 'text', 'description' => 'Optional folder for public pages, e.g. "site" serves /site/about (blank serves /about)'],
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $key => $meta) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => '',
                    'group' => 'content',
                    'type' => $meta['type'],
                    'description' => $meta['description'],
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
