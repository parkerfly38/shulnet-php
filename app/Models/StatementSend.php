<?php

namespace App\Models;

use App\Models\Concerns\HasGiver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One statement emailed, or waiting to be, to one person. The log of what went out, to whom, and what failed. */
class StatementSend extends Model
{
    use HasGiver;

    public const TYPE_ACCOUNT = 'account';

    public const TYPE_TAX = 'tax';

    public const QUEUED = 'queued';

    /** Claimed by a sender. Left like this only if the sender died, so it may or may not have gone out. */
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $fillable = [
        'batch', 'type', 'member_id', 'donor_id', 'email', 'period_start', 'period_end', 'status', 'error', 'sent_by', 'sent_at',
    ];

    protected $casts = [
        'period_start' => 'immutable_date',
        'period_end' => 'immutable_date',
        'sent_at' => 'datetime',
    ];

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
