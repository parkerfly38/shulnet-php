<?php

namespace App\Models;

use App\Traits\Auditable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One use of a room or item. Only approved ones hold the time. Change it through App\Services\Bookings\Bookings.
 * Times are wall-clock times where the synagogue is.
 */
class Booking extends Model
{
    use Auditable;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'bookable_resource_id', 'member_id', 'title', 'starts_at', 'ends_at', 'status', 'fee', 'notes', 'office_note',
        'invoice_id', 'invoice_item_id',
    ];

    protected $casts = [
        'starts_at' => 'immutable_datetime',
        'ends_at' => 'immutable_datetime',
        'fee' => 'decimal:2',
    ];

    public function resource(): BelongsTo
    {
        return $this->belongsTo(BookableResource::class, 'bookable_resource_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    /** Bookings that share any time with this period. One may start the moment another ends. */
    public function scopeOverlapping(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->where('starts_at', '<', $to->format('Y-m-d H:i:s'))->where('ends_at', '>', $from->format('Y-m-d H:i:s'));
    }

    /** "Sunday, January 10, 2027, 6:00 PM to 9:00 PM", for invoices and emails. */
    public function when(): string
    {
        $sameDay = $this->starts_at->isSameDay($this->ends_at);

        return $this->starts_at->format('l, F j, Y, g:i A').' to '.$this->ends_at->format($sameDay ? 'g:i A' : 'l, F j, Y, g:i A');
    }

    public function auditLabel(): string
    {
        return 'Booking '.$this->title;
    }
}
