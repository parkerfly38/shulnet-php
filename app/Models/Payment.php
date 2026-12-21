<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use Auditable;

    /** Sensitive fields: the audit log notes the change but not the values. */
    protected array $auditRedact = ['payment_details'];

    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    /** A bank payment that settled and was later returned; it no longer counts toward the invoice. */
    public const STATUS_REVERSED = 'reversed';

    /** Bank account (ACH / eCheck) payments, whichever processor took them. */
    public const METHOD_ACH = 'ach';

    protected $fillable = [
        'invoice_id',
        'member_id',
        'amount',
        'payment_method',
        'transaction_id',
        'status',
        'payment_details',
        'paid_at',
        'settled_at',
        'failure_reason',
    ];

    protected $casts = [
        'payment_details' => 'array',
        'paid_at' => 'datetime',
        'settled_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function auditLabel(): string
    {
        return 'Payment #'.$this->getKey().' on invoice #'.$this->invoice_id;
    }
}
