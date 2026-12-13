<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * An email address that opted out of fundraising appeals. Thank-you letters, pledge reminders
 * and tax receipts are about the person's own gifts, so they are still sent.
 */
class FundraisingUnsubscribe extends Model
{
    protected $fillable = ['email'];

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function isUnsubscribed(string $email): bool
    {
        return static::where('email', static::normalize($email))->exists();
    }

    /** Lower-cased addresses that opted out, for filtering a list of recipients. */
    public static function emails(): array
    {
        return static::pluck('email')->all();
    }

    public static function unsubscribe(string $email): void
    {
        static::firstOrCreate(['email' => static::normalize($email)]);
    }

    public static function resubscribe(string $email): void
    {
        static::where('email', static::normalize($email))->delete();
    }

    /** The token in an unsubscribe link: the address, encrypted, so links can't be guessed or altered. */
    public static function token(string $email): string
    {
        // URL-safe base64, since a "/" would break the route.
        return rtrim(strtr(base64_encode(Crypt::encryptString(static::normalize($email))), '+/', '-_'), '=');
    }

    public static function emailFromToken(string $token): ?string
    {
        $decoded = base64_decode(strtr($token, '-_', '+/'), true);

        try {
            $email = $decoded === false ? null : Crypt::decryptString($decoded);
        } catch (DecryptException) {
            return null;
        }

        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    public static function url(string $email): string
    {
        return route('fundraising.unsubscribe', ['token' => static::token($email)]);
    }
}
