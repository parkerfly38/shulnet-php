<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    use Auditable;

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

    public function auditLabel(): string
    {
        return 'Setting '.$this->key;
    }
}
