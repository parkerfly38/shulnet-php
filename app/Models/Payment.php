<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /** A refund sent to the processor whose answer is not recorded yet, or was unclear. */
    public const STATUS_PROCESSING = 'processing';

    /** Bank account (ACH / eCheck) payments, whichever processor took them. */
    public const METHOD_ACH = 'ach';

    protected $fillable = [
        'invoice_id',
        'member_id',
        'amount',
        'payment_method',
        'transaction_id',
        'paypal_order_id',
        'status',
        'payment_details',
        'paid_at',
        'settled_at',
        'failure_reason',
        'refund_of_id',
        'refund_reason',
        'refunded_by',
        'refund_key',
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

    /** The payment this row gives money back for; set only on refunds, whose amount is negative. */
    public function refundOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refund_of_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refund_of_id');
    }

    public function refundedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function isRefund(): bool
    {
        return $this->refund_of_id !== null;
    }

    /** A refund that failed or is still being processed: the office's business, not the member's. */
    public function isUnfinishedRefund(): bool
    {
        return $this->isRefund() && $this->status !== self::STATUS_COMPLETED;
    }

    /** What is left to refund. A refund still being processed counts as taken, so it can't go out twice. */
    public function refundableAmount(): float
    {
        if ($this->isRefund() || $this->status !== self::STATUS_COMPLETED) {
            return 0.0;
        }

        return max(0, $this->netAmount([self::STATUS_COMPLETED, self::STATUS_PROCESSING]));
    }

    /**
     * This payment less its refunds.
     *
     * @param  list<string>  $statuses  which refunds to take off
     */
    public function netAmount(array $statuses = [self::STATUS_COMPLETED]): float
    {
        return round((float) $this->amount + (float) $this->refunds->whereIn('status', $statuses)->sum('amount'), 2);
    }

    /** Who took the money. Bank payments name it in their details; the others are named after it. */
    public function processor(): ?string
    {
        return $this->payment_method === self::METHOD_ACH ? ($this->payment_details['processor'] ?? null) : $this->payment_method;
    }

    /** The processor that can return this money, or null when the office has to (a check, cash, no reference). */
    public function refundProcessor(): ?string
    {
        $processor = $this->processor();

        return in_array($processor, ['stripe', 'authorize_net', 'paypal'], true) && $this->processorReference() ? $processor : null;
    }

    public function processorReference(): ?string
    {
        // PayPal refunds need the capture ID, which older payments kept only in the details.
        $capture = $this->payment_method === 'paypal' ? data_get($this->payment_details, 'purchase_units.0.payments.captures.0.id') : null;

        return $capture ?? $this->transaction_id;
    }

    public function auditLabel(): string
    {
        return ($this->isRefund() ? 'Refund' : 'Payment').' #'.$this->getKey().' on invoice #'.$this->invoice_id;
    }
}
