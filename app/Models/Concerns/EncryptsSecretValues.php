<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Key/value settings rows whose `value` holds a credential (API secrets, auth tokens, passwords).
 *
 * Secret values are stored encrypted with APP_KEY, marked by a prefix, so the stored value says
 * whether it is encrypted. Reading `value` decrypts it, which covers Setting::get() and direct
 * queries such as Setting::where('key', ...)->value('value') alike. A plaintext value (from before
 * encryption, or written by raw SQL) still reads as itself and is encrypted the next time it is saved.
 *
 * Using models define isSecretKey(). If APP_KEY changes without the old key in APP_PREVIOUS_KEYS,
 * a secret can't be decrypted: it reads as null and a warning is logged, so the admin re-enters it.
 */
trait EncryptsSecretValues
{
    public const ENCRYPTED_PREFIX = 'enc:v1:';

    /** Shown in admin forms in place of a stored secret; a submitted mask leaves the secret as it is. */
    public const MASK = '••••••••';

    abstract public static function isSecretKey(string $key, ?string $type = null): bool;

    public static function bootEncryptsSecretValues(): void
    {
        static::saving(function (self $setting) {
            $raw = $setting->getAttributes()['value'] ?? null;

            if (is_string($raw) && $raw !== '' && ! static::isEncrypted($raw)
                && static::isSecretKey((string) $setting->getAttributes()['key'], $setting->getAttributes()['type'] ?? null)) {
                $setting->setRawAttributes(['value' => static::encryptValue($raw)] + $setting->getAttributes());
            }
        });
    }

    protected function value(): Attribute
    {
        return Attribute::get(fn ($value) => static::decryptValue($value));
    }

    public static function isEncrypted(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::ENCRYPTED_PREFIX);
    }

    public static function encryptValue(string $value): string
    {
        return self::ENCRYPTED_PREFIX.Crypt::encryptString($value);
    }

    public static function decryptValue(mixed $value): mixed
    {
        if (! static::isEncrypted($value)) {
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, strlen(self::ENCRYPTED_PREFIX)));
        } catch (DecryptException) {
            Log::warning(class_basename(static::class).': a stored secret could not be decrypted. APP_KEY may have changed; re-enter the secret or add the old key to APP_PREVIOUS_KEYS.');

            return null;
        }
    }

    /** True when a submitted form value is the mask rather than a new secret. */
    public static function isMasked(mixed $value): bool
    {
        return is_string($value) && str_contains($value, '••••');
    }
}
