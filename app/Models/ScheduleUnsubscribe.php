<?php

namespace App\Models;

use App\Models\Concerns\EmailOptOut;
use Illuminate\Database\Eloquent\Model;

/** An email address that opted out of the weekly service schedule. */
class ScheduleUnsubscribe extends Model
{
    use EmailOptOut;

    protected $fillable = ['email'];

    public static function url(string $email): string
    {
        return route('service-schedule.unsubscribe', ['token' => static::token($email)]);
    }
}
