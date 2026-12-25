<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One text to one member: the queue before it goes out, and the log of what became of it. */
class SmsMessage extends Model
{
    public const QUEUED = 'queued';

    /** Claimed by a run. Left like this only if the run died, so it may or may not have gone out. */
    public const SENDING = 'sending';

    /** Twilio has it. */
    public const SENT = 'sent';

    public const DELIVERED = 'delivered';

    /** The carrier couldn't deliver it. */
    public const UNDELIVERED = 'undelivered';

    public const FAILED = 'failed';

    /** Not sent, because consent was withdrawn or it waited too long. */
    public const SKIPPED = 'skipped';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::QUEUED, self::SENDING, self::SENT, self::DELIVERED, self::UNDELIVERED, self::FAILED, self::SKIPPED, self::CANCELLED,
    ];

    /** Written by the office. */
    public const OFFICE = 'office';

    public const YAHRZEIT = 'yahrzeit';

    public const HONOR = 'honor';

    public const INVOICE = 'invoice';

    protected $fillable = ['sms_batch_id', 'member_id', 'phone', 'kind', 'body', 'status', 'error', 'twilio_sid', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(SmsBatch::class, 'sms_batch_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
