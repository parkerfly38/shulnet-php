<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One period during which a member is on autopay. Turning autopay off ends the row rather than deleting it,
 * so the authorization the member gave stays on record.
 */
class AutopayEnrollment extends Model
{
    use Auditable;

    protected $fillable = ['member_id', 'starts_on', 'authorization_text', 'ended_at', 'ended_by'];

    protected $casts = [
        'starts_on' => 'date',
        'ended_at' => 'datetime',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    public function auditLabel(): string
    {
        return 'Autopay for member #'.$this->member_id;
    }
}
