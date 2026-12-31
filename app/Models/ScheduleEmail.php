<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One week's schedule emailed to one address. There is never a second row for a week. */
class ScheduleEmail extends Model
{
    /** Claimed by a run. Left like this only if the run died, so it may or may not have gone out. */
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $fillable = ['week_start', 'email', 'status', 'error', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];
}
