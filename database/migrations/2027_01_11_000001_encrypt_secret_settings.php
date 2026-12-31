<?php

use App\Models\EmailSetting;
use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Encrypts the credentials already stored in `settings` and `email_settings` (payment, Zoom,
 * Twilio and mail provider secrets) with APP_KEY. From here on the models encrypt them on save.
 * Cached copies are dropped too: the cache store (the database by default) held them in plaintext.
 *
 * Back up APP_KEY: without it, these secrets can't be read and have to be entered again.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->each('settings', fn ($row) => Setting::isSecretKey($row->key, $row->type ?? null), 'setting_', function (string $value) {
            return Setting::isEncrypted($value) ? null : Setting::encryptValue($value);
        });

        $this->each('email_settings', fn ($row) => EmailSetting::isSecretKey($row->key), 'email_setting_', function (string $value) {
            return EmailSetting::isEncrypted($value) ? null : EmailSetting::encryptValue($value);
        });

        Cache::forget('email_settings_all');
    }

    public function down(): void
    {
        $decrypt = function (string $value) {
            if (! Setting::isEncrypted($value)) {
                return null;
            }

            try {
                return Crypt::decryptString(substr($value, strlen(Setting::ENCRYPTED_PREFIX)));
            } catch (DecryptException) {
                return null; // Unreadable with this APP_KEY: leave it for an admin to re-enter.
            }
        };

        $this->each('settings', fn ($row) => Setting::isSecretKey($row->key, $row->type ?? null), 'setting_', $decrypt);
        $this->each('email_settings', fn ($row) => EmailSetting::isSecretKey($row->key), 'email_setting_', $decrypt);
    }

    /** Rewrites each matching non-blank value with $transform; a null result leaves the row alone. */
    private function each(string $table, callable $isSecret, string $cachePrefix, callable $transform): void
    {
        foreach (DB::table($table)->get() as $row) {
            if (! $isSecret($row) || $row->value === null || $row->value === '') {
                continue;
            }

            $new = $transform($row->value);

            if ($new !== null) {
                DB::table($table)->where('id', $row->id)->update(['value' => $new, 'updated_at' => now()]);
            }

            Cache::forget($cachePrefix.$row->key);
        }
    }
};
