<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where autopay stands on one invoice. An invoice autopay hasn't tried has no row.
 */
class AutopayCharge extends Model
{
    use Auditable;

    /** Sent to the processor; no answer recorded yet. */
    public const PROCESSING = 'processing';

    /** A bank debit was accepted and is waiting to clear. */
    public const CLEARING = 'clearing';

    public const PAID = 'paid';

    /** Failed; will be tried again on next_attempt_on. */
    public const RETRYING = 'retrying';

    /** Autopay has given up; the invoice needs attention. */
    public const FAILED = 'failed';

    /** A refund reopened the invoice; autopay leaves it to the office. */
    public const STOPPED = 'stopped';

    protected $fillable = ['invoice_id', 'payment_id', 'status', 'attempts', 'last_attempt_at', 'next_attempt_on', 'last_error'];

    protected $casts = [
        'attempts' => 'integer',
        'last_attempt_at' => 'datetime',
        'next_attempt_on' => 'date',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function auditLabel(): string
    {
        return 'Autopay on invoice #'.$this->invoice_id;
    }
}
