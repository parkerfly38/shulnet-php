<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/** One dated place on a sign-up sheet, for one member. */
class FormSlot extends Model
{
    protected $fillable = ['form_id', 'label', 'date', 'start_time', 'price'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'price' => 'decimal:2',
    ];

    public function form(): BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    public function claim(): HasOne
    {
        return $this->hasOne(FormSlotClaim::class);
    }

    /** "Friday, January 8, 2027 at 6:30 PM" */
    public function when(): string
    {
        return $this->date->format('l, F j, Y')
            .($this->start_time ? ' at '.Carbon::createFromFormat('H:i', $this->start_time)->format('g:i A') : '');
    }
}
