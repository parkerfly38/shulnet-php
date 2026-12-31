<?php

namespace App\Models;

use App\Models\Concerns\HasGiver;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money received for a campaign: the single record behind progress, receipts and reports. */
class Gift extends Model
{
    use Auditable, HasGiver;

    public const METHODS = ['online', 'check', 'cash', 'wire_transfer', 'stock', 'other'];

    protected $fillable = [
        'campaign_id',
        'pledge_id',
        'member_id',
        'donor_id',
        'amount',
        'benefit_value',
        'received_on',
        'method',
        'reference',
        'settlement_status',
        'settlement_processor',
        'payment_id',
        'invoice_item_id',
        'dedication_type',
        'dedication_name',
        'yahrzeit_id',
        'is_anonymous',
        'thanked_at',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'benefit_value' => 'decimal:2',
        'received_on' => 'date',
        'is_anonymous' => 'boolean',
        'thanked_at' => 'datetime',
    ];

    /** A bank gift waiting to clear. Hidden by the "settled" scope until it does. */
    public const SETTLEMENT_PENDING = 'pending';

    public const SETTLEMENT_FAILED = 'failed';

    protected static function booted(): void
    {
        // Money counts only once it is in hand: pending and failed bank gifts stay out of every total,
        // list and receipt. Use withoutGlobalScope('settled') to reach them.
        static::addGlobalScope('settled', fn ($query) => $query->whereNull($query->qualifyColumn('settlement_status')));

        $refreshPledge = function (self $gift) {
            foreach (array_unique(array_filter([$gift->pledge_id, $gift->getOriginal('pledge_id')])) as $pledgeId) {
                Pledge::find($pledgeId)?->refreshStatus();
            }
        };

        static::saved($refreshPledge);
        static::deleted($refreshPledge);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(FundraisingCampaign::class, 'campaign_id');
    }

    public function pledge(): BelongsTo
    {
        return $this->belongsTo(Pledge::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function yahrzeit(): BelongsTo
    {
        return $this->belongsTo(Yahrzeit::class);
    }

    /** The tax-deductible portion: what was given minus the value of anything received. */
    public function getDeductibleAmountAttribute(): float
    {
        return max(0, round((float) $this->amount - (float) $this->benefit_value, 2));
    }

    public function auditLabel(): string
    {
        return 'Gift #'.$this->getKey();
    }
}
