<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Zoom credentials now live in the settings table (Settings → Integrations) instead of .env.
 * Installs that set ZOOM_* in .env get those values copied into any setting that is still blank,
 * so Zoom keeps working after the upgrade. A value an admin already entered is never overwritten.
 */
return new class extends Migration
{
    private const SETTINGS = [
        'zoom_account_id' => ['env' => 'ZOOM_ACCOUNT_ID', 'type' => 'text', 'description' => 'Zoom Account ID for Server-to-Server OAuth'],
        'zoom_client_id' => ['env' => 'ZOOM_CLIENT_ID', 'type' => 'text', 'description' => 'Zoom Client ID for Server-to-Server OAuth'],
        'zoom_client_secret' => ['env' => 'ZOOM_CLIENT_SECRET', 'type' => 'password', 'description' => 'Zoom Client Secret for Server-to-Server OAuth'],
        'zoom_user_id' => ['env' => 'ZOOM_USER_ID', 'type' => 'text', 'description' => 'Zoom User ID (use "me" for account owner)'],
    ];

    public function up(): void
    {
        foreach (self::SETTINGS as $key => $meta) {
            // A cached config from before this release still holds services.zoom; otherwise read .env.
            $fromEnv = trim((string) (config('services.zoom.'.substr($key, 5)) ?: env($meta['env'], '')));

            $row = DB::table('settings')->where('key', $key)->first();

            if (! $row) {
                DB::table('settings')->insert([
                    'key' => $key,
                    'value' => $fromEnv !== '' ? $fromEnv : ($key === 'zoom_user_id' ? 'me' : ''),
                    'group' => 'integrations',
                    'type' => $meta['type'],
                    'description' => $meta['description'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } elseif ($fromEnv !== '' && $this->isBlank($key, $row->value)) {
                DB::table('settings')->where('key', $key)->update(['value' => $fromEnv, 'updated_at' => now()]);
            }

            Cache::forget("setting_{$key}");
        }
    }

    public function down(): void
    {
        // Nothing to undo: the copied values stay where an admin can see and edit them.
    }

    // "me" is the seeded default for the user, so a real ZOOM_USER_ID in .env replaces it.
    private function isBlank(string $key, ?string $value): bool
    {
        $value = trim((string) $value);

        return $value === '' || ($key === 'zoom_user_id' && $value === 'me');
    }
};
