<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One automatic reminder to one mourner: the log of what went out. There is never a second row for a step in a year. */
class YahrzeitReminder extends Model
{
    /** Claimed by a run. Left like this only if the run died, so it may or may not have gone out. */
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $fillable = ['yahrzeit_id', 'member_id', 'hebrew_year', 'days_before', 'status', 'sent_by', 'error', 'sent_at'];

    protected $casts = [
        'hebrew_year' => 'integer',
        'days_before' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function yahrzeit(): BelongsTo
    {
        return $this->belongsTo(Yahrzeit::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
