<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * A custom form. With is_sign_up it is a sign-up sheet: members take its dated slots in the member portal, and
 * the schema holds any extra questions (see App\Services\SignUps).
 */
class Form extends Model
{
    protected $fillable = [
        'name',
        'description',
        'schema',
        'is_active',
        'is_sign_up',
        'gl_account_id',
        'reminder_days',
        'note_id',
    ];

    protected $casts = [
        'schema' => 'array',
        'is_active' => 'boolean',
        'is_sign_up' => 'boolean',
        'reminder_days' => 'integer',
    ];

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function slots(): HasMany
    {
        return $this->hasMany(FormSlot::class)->orderBy('date')->orderBy('start_time')->orderBy('id');
    }

    public function claims(): HasManyThrough
    {
        return $this->hasManyThrough(FormSlotClaim::class, FormSlot::class);
    }

    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    /** The member care alert this sheet is for. Never shown to members. */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    public function scopeSignUpSheets(Builder $query): Builder
    {
        return $query->where('is_sign_up', true);
    }
}
