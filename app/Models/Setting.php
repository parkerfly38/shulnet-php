<?php

namespace App\Models;

use App\Models\Concerns\EncryptsSecretValues;
use App\Services\Sms\SmsSettings;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use Auditable;
    use EncryptsSecretValues;

    /**
     * Credentials stored encrypted (see EncryptsSecretValues). Any setting of type "password"
     * is treated as secret too, so a new credential setting is covered by its type alone.
     */
    public const SECRET_KEYS = [
        'stripe_secret_key',
        'stripe_webhook_secret',
        'authorize_net_transaction_key',
        'paypal_secret',
        'zoom_client_secret',
        SmsSettings::AUTH_TOKEN,
        'smtp_password',
    ];

    /** Sensitive fields: the audit log notes the change but not the values. */
    protected array $auditRedact = ['value'];

    use HasFactory;
    protected $fillable = [
        'key',
        'value',
        'group',
        'type',
        'description',
    ];

    /**
     * Get a setting value by key.
     */
    public static function get(string $key, $default = null)
    {
        // Secrets are never cached: the cache store (the database by default) would hold them in plaintext.
        if (static::isSecretKey($key)) {
            return self::where('key', $key)->first()?->value ?? $default;
        }

        return Cache::remember("setting_{$key}", 3600, function () use ($key, $default) {
            $setting = self::where('key', $key)->first();

            return $setting ? $setting->value : $default;
        });
    }

    /**
     * Set a setting value.
     */
    public static function set(string $key, $value): void
    {
        self::updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
        Cache::forget("setting_{$key}");
    }

    /**
     * Get all settings grouped by category.
     */
    public static function getAllGrouped(): array
    {
        return self::all()->groupBy('group')->toArray();
    }

    /**
     * Clear all settings cache.
     */
    public static function clearCache(): void
    {
        Cache::flush();
    }

    public static function isSecretKey(string $key, ?string $type = null): bool
    {
        return $type === 'password' || in_array($key, self::SECRET_KEYS, true);
    }

    /** True for this row's key and type. */
    public function isSecret(): bool
    {
        return static::isSecretKey((string) $this->key, $this->type);
    }

    public function auditLabel(): string
    {
        return 'Setting '.$this->key;
    }
}
