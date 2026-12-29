<?php

namespace App\Models;

use App\Models\Concerns\EmailOptOut;
use Illuminate\Database\Eloquent\Model;

/**
 * An email address that opted out of fundraising appeals. Thank-you letters, pledge reminders
 * and tax receipts are about the person's own gifts, so they are still sent.
 */
class FundraisingUnsubscribe extends Model
{
    use EmailOptOut;

    protected $fillable = ['email'];

    public static function url(string $email): string
    {
        return route('fundraising.unsubscribe', ['token' => static::token($email)]);
    }
}
