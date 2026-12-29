<?php

namespace App\Models;

use App\Services\Fundraising\PledgeService;
use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

class Invoice extends Model
{
    use Auditable;

    use HasFactory;
    protected $fillable = [
        'member_id',
        'invoiceable_type',
        'invoiceable_id',
        'invoice_number',
        'invoice_date',
        'due_date',
        'status',
        'subtotal',
        'tax_amount',
        'total',
        'amount_paid',
        'notes',
        'recurring',
        'recurring_interval',
        'recurring_interval_count',
        'next_invoice_date',
        'last_invoice_date',
        'recurring_end_date',
        'parent_invoice_id',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'next_invoice_date' => 'date',
        'last_invoice_date' => 'date',
        'recurring_end_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'recurring' => 'boolean',
        'recurring_interval_count' => 'integer',
    ];

    /**
     * Get the remaining balance on the invoice
     */
    public function getBalanceAttribute(): float
    {
        return (float) ($this->total - $this->amount_paid);
    }

    /** Bank payments submitted but not yet settled. They don't count in amount_paid until they clear. */
    public function pendingAmount(): float
    {
        return round((float) ($this->attributes['pending_amount']
            ?? $this->payments()->where('status', Payment::STATUS_PENDING)->sum('amount')), 2);
    }

    /** What can still be paid now: the balance less any bank payment that is on its way. */
    public function payableBalance(): float
    {
        return max(0, round($this->balance - $this->pendingAmount(), 2));
    }

    /** The status to show people: "pending" while a bank payment is clearing and the invoice isn't paid. */
    public function displayStatus(): string
    {
        return ! in_array($this->status, ['paid', 'cancelled'], true) && $this->pendingAmount() > 0 ? 'pending' : $this->status;
    }

    /**
     * Check if invoice is fully paid
     */
    public function isFullyPaid(): bool
    {
        return $this->balance <= 0;
    }

    /**
     * Check if invoice has partial payment
     */
    public function hasPartialPayment(): bool
    {
        return $this->amount_paid > 0 && $this->balance > 0;
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function invoiceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('sort_order');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function eventRsvps(): HasMany
    {
        return $this->hasMany(EventRSVP::class);
    }

    /** Reminder emails about this invoice, newest first. */
    public function reminders(): HasMany
    {
        return $this->hasMany(InvoiceReminder::class)->latest('id');
    }

    /** Where autopay stands on this invoice; null until autopay tries it. */
    public function autopayCharge(): HasOne
    {
        return $this->hasOne(AutopayCharge::class);
    }

    public function parentInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'parent_invoice_id');
    }

    public function childInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'parent_invoice_id');
    }

    public function membershipPeriods(): HasMany
    {
        return $this->hasMany(MembershipPeriod::class);
    }

    /**
     * Record a completed payment against this invoice: spread it over the lines in sort order, update
     * the invoice's paid amount and status, and record a campaign gift for any pledge lines it pays.
     *
     * @param  float|null  $amount  only this much of the payment, when a refund of it fell through
     */
    public function applyPayment(Payment $payment, ?float $amount = null): void
    {
        DB::transaction(function () use ($payment, $amount) {
            $amount = round($amount ?? (float) $payment->amount, 2);
            $remaining = $amount;

            foreach ($this->items()->orderBy('sort_order')->orderBy('id')->get() as $item) {
                if ($remaining <= 0) {
                    break;
                }

                $itemBalance = round((float) $item->total - (float) $item->amount_paid, 2);

                if ($itemBalance <= 0) {
                    continue;
                }

                $applied = min($remaining, $itemBalance);
                $item->amount_paid = (float) $item->amount_paid + $applied;
                $item->save();
                $remaining = round($remaining - $applied, 2);

                if ($item->pledge_id) {
                    app(PledgeService::class)->recordInvoiceItemPayment($item, $applied, $payment);
                }
            }

            $amountPaid = (float) $this->amount_paid + $amount;

            $this->update([
                'amount_paid' => $amountPaid,
                'status' => $amountPaid >= (float) $this->total ? 'paid' : 'partial',
            ]);
        });
    }

    /**
     * Take back a payment that had been applied, e.g. a bank debit returned after it settled. The lines are
     * re-spread over what is still paid, gifts the payment recorded for pledge lines are removed (so the
     * pledge reopens), and the invoice goes back to partial, overdue or open.
     */
    public function reversePayment(Payment $payment, ?string $reason = null): void
    {
        DB::transaction(function () use ($payment, $reason) {
            Gift::withoutGlobalScope('settled')->where('payment_id', $payment->id)->get()->each->delete();

            $payment->update(['status' => Payment::STATUS_REVERSED, 'failure_reason' => $reason]);

            // Any part already refunded came off the invoice then.
            $paid = max(0, round((float) $this->amount_paid - $payment->netAmount(), 2));
            $remaining = $paid;

            foreach ($this->items()->orderBy('sort_order')->orderBy('id')->get() as $item) {
                $applied = min($remaining, (float) $item->total);
                $item->update(['amount_paid' => $applied]);
                $remaining = round($remaining - $applied, 2);
            }

            $this->update(['amount_paid' => $paid, 'status' => $this->statusWhenPaid($paid)]);
        });
    }

    /** The status that fits once money has come back off the invoice. */
    public function statusWhenPaid(float $paid): string
    {
        return match (true) {
            $paid >= (float) $this->total => 'paid',
            $paid > 0 => 'partial',
            $this->due_date && $this->due_date->isPast() => 'overdue',
            default => 'open',
        };
    }

    /**
     * Calculate totals from items
     */
    public function calculateTotals(): void
    {
        $this->subtotal = $this->items->sum('total');
        $this->total = $this->subtotal + $this->tax_amount;
    }

    /**
     * Generate the next invoice number
     */
    public static function generateInvoiceNumber(): string
    {
        // Older screens also wrote numbers like INV-2026-000085, so read only plain INV-nnnnnn numbers
        // and skip any number already taken; the newest invoice's number alone could repeat one.
        $highest = self::where('invoice_number', 'like', 'INV-%')->pluck('invoice_number')
            ->map(fn (string $n) => preg_match('/^INV-(\d+)$/', $n, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        do {
            $candidate = 'INV-'.str_pad((string) ++$highest, 6, '0', STR_PAD_LEFT);
        } while (self::where('invoice_number', $candidate)->exists());

        return $candidate;
    }

    /**
     * Check if invoice is overdue
     */
    public function isOverdue(): bool
    {
        return $this->status !== 'paid' && $this->due_date->isPast();
    }

    /**
     * Create next recurring invoice
     */
    public function createNextRecurringInvoice(): ?Invoice
    {
        if (! $this->recurring || ! $this->next_invoice_date) {
            return null;
        }

        // Check if recurring has ended
        if ($this->recurring_end_date && $this->next_invoice_date->isAfter($this->recurring_end_date)) {
            return null;
        }

        // Create new invoice
        $newInvoice = $this->replicate(['invoice_number', 'invoice_date', 'due_date', 'status']);
        $newInvoice->invoice_number = self::generateInvoiceNumber();
        $newInvoice->invoice_date = $this->next_invoice_date;
        $newInvoice->due_date = $this->next_invoice_date->copy()->addDays(30);
        $newInvoice->status = 'draft';
        // What was paid on this invoice doesn't carry over to the next one.
        $newInvoice->amount_paid = 0;
        $newInvoice->parent_invoice_id = $this->id;
        $newInvoice->last_invoice_date = null;

        // Calculate next invoice date
        $newInvoice->next_invoice_date = $this->calculateNextDate($this->next_invoice_date);

        $newInvoice->save();

        // Copy items
        foreach ($this->items as $item) {
            $newItem = $item->replicate();
            $newItem->invoice_id = $newInvoice->id;
            $newItem->amount_paid = 0;
            $newItem->save();
        }

        // Update this invoice's last invoice date
        $this->last_invoice_date = $this->next_invoice_date;
        $this->next_invoice_date = $newInvoice->next_invoice_date;
        $this->save();

        return $newInvoice;
    }

    /**
     * Calculate next date based on interval
     */
    protected function calculateNextDate(Carbon $fromDate): Carbon
    {
        $date = $fromDate->copy();

        switch ($this->recurring_interval) {
            case 'daily':
                return $date->addDays($this->recurring_interval_count);
            case 'weekly':
                return $date->addWeeks($this->recurring_interval_count);
            case 'monthly':
                return $date->addMonths($this->recurring_interval_count);
            case 'yearly':
                return $date->addYears($this->recurring_interval_count);
            default:
                return $date;
        }
    }

    public function auditLabel(): string
    {
        return 'Invoice '.($this->invoice_number ?: '#'.$this->getKey());
    }
}
