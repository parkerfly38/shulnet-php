<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The repeat rule of a recurring event. Each occurrence is its own Event row (series_id, original_start).
 */
class EventSeries extends Model
{
    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    public const WEEKDAYS = ['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'];

    public const MONTHLY_MODES = ['day_of_month', 'weekday'];

    protected $table = 'event_series';

    protected $fillable = [
        'starts_at',
        'duration_minutes',
        'frequency',
        'interval',
        'by_day',
        'monthly_mode',
        'until',
        'count',
        'exdates',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'duration_minutes' => 'integer',
        'interval' => 'integer',
        'by_day' => 'array',
        'until' => 'date',
        'count' => 'integer',
        'exdates' => 'array',
    ];

    public function events(): HasMany
    {
        return $this->hasMany(Event::class, 'series_id')->orderBy('event_start');
    }

    /** The rule as the form edits it. */
    public function toRule(): array
    {
        return [
            'frequency' => $this->frequency,
            'interval' => $this->interval,
            'by_day' => $this->by_day ?? [],
            'monthly_mode' => $this->monthly_mode,
            'until' => $this->until?->toDateString(),
            'count' => $this->count,
        ];
    }

    public function addExdate(string $date): void
    {
        $this->exdates = array_values(array_unique([...($this->exdates ?? []), $date]));
        $this->save();
    }
}
