<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A room, or an item such as a Torah scroll, that can be booked. The rules are in App\Services\Bookings. */
class BookableResource extends Model
{
    use Auditable;

    public const KINDS = ['room', 'item'];

    protected $fillable = [
        'name', 'kind', 'description', 'is_active', 'weekly_hours', 'notice_days', 'advance_days', 'max_hours',
        'buffer_minutes', 'allows_overnight', 'fee', 'gl_account_id',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'weekly_hours' => 'array',
        'notice_days' => 'integer',
        'advance_days' => 'integer',
        'max_hours' => 'integer',
        'buffer_minutes' => 'integer',
        'allows_overnight' => 'boolean',
        'fee' => 'decimal:2',
    ];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    public function auditLabel(): string
    {
        return 'Bookable '.$this->kind.' '.$this->name;
    }
}
