<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A birthday or anniversary a member added for themselves. Only that member ever sees it,
 * so it is deliberately not Auditable: the audit log would show it to the office.
 */
class PersonalEvent extends Model
{
    public const TYPES = ['birthday', 'anniversary'];

    protected $fillable = ['type', 'name', 'calendar', 'day', 'month', 'year'];

    protected $casts = ['day' => 'integer', 'year' => 'integer'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
