<?php

use App\Services\LobbyDisplay\DisplayPolicy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DESCRIPTIONS = [
        DisplayPolicy::ENABLED => 'Whether the lobby display can be opened',
        DisplayPolicy::TOKEN => 'The secret part of the lobby display address',
        DisplayPolicy::LAYOUT => 'Lobby display layout: rotate (one panel at a time) or side (times stay at the side)',
        DisplayPolicy::PANELS => 'Lobby display panels, in order',
        DisplayPolicy::SECONDS => 'Seconds each lobby display panel stays up',
        DisplayPolicy::LOCALE => 'Lobby display language',
    ];

    public function up(): void
    {
        foreach (self::DESCRIPTIONS as $key => $description) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => DisplayPolicy::DEFAULTS[$key],
                    'group' => DisplayPolicy::GROUP,
                    'type' => $key === DisplayPolicy::ENABLED ? 'boolean' : 'text',
                    'description' => $description,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            Cache::forget('setting_'.$key);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('group', DisplayPolicy::GROUP)->delete();

        foreach (array_keys(self::DESCRIPTIONS) as $key) {
            Cache::forget('setting_'.$key);
        }
    }
};
