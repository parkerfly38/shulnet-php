<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One reminder step for one invoice: the log of what went out. There is never a second row for a step. */
class InvoiceReminder extends Model
{
    /** Claimed by a run. Left like this only if the run died, so it may or may not have gone out. */
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $fillable = ['invoice_id', 'days_from_due', 'email', 'phone', 'status', 'error', 'sent_at'];

    protected $casts = [
        'days_from_due' => 'integer',
        'sent_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
