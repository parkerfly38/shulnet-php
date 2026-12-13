<?php

namespace App\Models;

use App\Models\Concerns\HasGiver;
use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A promise to give. A member's pledge is billed as invoice lines (one invoice per installment);
 * money received against it is recorded as gifts, so paid = the sum of its gifts.
 */
class Pledge extends Model
{
    use Auditable, HasGiver;

    public const SCHEDULES = ['one_time', 'monthly', 'quarterly', 'annually'];

    public const DEDICATION_TYPES = ['none', 'honor', 'memory'];

    protected $fillable = [
        'campaign_id',
        'member_id',
        'donor_id',
        'amount',
        'pledged_on',
        'schedule',
        'installments',
        'first_due_on',
        'dedication_type',
        'dedication_name',
        'yahrzeit_id',
        'is_anonymous',
        'status',
        'notes',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'pledged_on' => 'date',
        'first_due_on' => 'date',
        'installments' => 'integer',
        'is_anonymous' => 'boolean',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(FundraisingCampaign::class, 'campaign_id');
    }

    public function yahrzeit(): BelongsTo
    {
        return $this->belongsTo(Yahrzeit::class);
    }

    public function gifts(): HasMany
    {
        return $this->hasMany(Gift::class);
    }

    public function invoiceItems(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function getPaidAmountAttribute(): float
    {
        return round((float) ($this->attributes['gifts_sum_amount'] ?? $this->gifts()->sum('amount')), 2);
    }

    public function getBalanceAttribute(): float
    {
        return $this->status === 'cancelled' ? 0.0 : max(0, round((float) $this->amount - $this->paid_amount, 2));
    }

    /**
     * Installment due dates and amounts. Cents left over from an uneven split go on the first installment.
     *
     * @return list<array{due_on: Carbon, amount: float}>
     */
    public function installmentPlan(): array
    {
        $count = $this->schedule === 'one_time' ? 1 : max(1, (int) $this->installments);
        $cents = (int) round((float) $this->amount * 100);
        $each = intdiv($cents, $count);
        $plan = [];

        for ($i = 0; $i < $count; $i++) {
            $due = $this->first_due_on->copy();
            $due = match ($this->schedule) {
                'monthly' => $due->addMonthsNoOverflow($i),
                'quarterly' => $due->addMonthsNoOverflow($i * 3),
                'annually' => $due->addYearsNoOverflow($i),
                default => $due,
            };

            $plan[] = [
                'due_on' => $due,
                'amount' => ($each + ($i === 0 ? $cents - $each * $count : 0)) / 100,
            ];
        }

        return $plan;
    }

    /** Mark fulfilled once paid in full, or back to active if a gift was removed. */
    public function refreshStatus(): void
    {
        if ($this->status === 'cancelled') {
            return;
        }

        $this->unsetRelation('gifts');
        unset($this->attributes['gifts_sum_amount']);

        $this->status = $this->paid_amount >= (float) $this->amount ? 'fulfilled' : 'active';
        $this->saveQuietly();
    }

    public function auditLabel(): string
    {
        return 'Pledge #'.$this->getKey();
    }
}
