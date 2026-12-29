<?php

namespace App\Models;

use App\Services\WorshipSchedule\SchedulePolicy;
use App\Services\WorshipSchedule\ServiceRule;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A regular service (Shacharit, Mincha) and the rules for its time. Its events are made by
 * App\Services\WorshipSchedule\ScheduleGenerator, one a day at most.
 *
 * What the office changes by hand is recorded here and on the event, whichever page or API it was changed from:
 * an edited event becomes an exception, and a deleted one's date goes into skipped_dates.
 */
class WorshipService extends Model
{
    use Auditable;

    protected $fillable = ['name', 'location', 'duration_minutes', 'active', 'rules', 'skipped_dates'];

    protected $casts = [
        'duration_minutes' => 'integer',
        'active' => 'boolean',
        'rules' => 'array',
        'skipped_dates' => 'array',
    ];

    protected static function booted(): void
    {
        // Past services stay on the calendar as plain events. Coming ones go, except any someone registered for.
        static::deleting(function (self $service) {
            $coming = $service->events()->where('service_date', '>=', SchedulePolicy::now()->toDateString())
                ->whereDoesntHave('rsvps')->get();
            $service->events()->update(['worship_service_id' => null, 'service_date' => null, 'is_exception' => false]);
            $coming->each(fn (Event $event) => $event->setRawAttributes(['worship_service_id' => null] + $event->getAttributes(), true)->delete());
        });
    }

    /** Called when an event of a service is changed other than by the schedule. */
    public static function eventChanged(Event $event): void
    {
        $event->is_exception = true;
    }

    /** Called when an event of a service is deleted other than by the schedule. */
    public static function eventDeleted(Event $event): void
    {
        self::find($event->worship_service_id)?->skip(substr($event->service_date, 0, 10));
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** @return list<ServiceRule> */
    public function serviceRules(): array
    {
        return array_map(ServiceRule::fromArray(...), $this->rules);
    }

    public function isSkipped(string $date): bool
    {
        return in_array($date, $this->skipped_dates ?? [], true);
    }

    /** @param  string  $date  Y-m-d */
    public function skip(string $date): void
    {
        $this->update(['skipped_dates' => collect($this->skipped_dates)->push($date)->unique()->sort()->values()->all()]);
    }

    /** Forget what was changed by hand on a date, so the next run puts back what the rules give. */
    public function followRules(string $date): void
    {
        $this->update(['skipped_dates' => array_values(array_diff($this->skipped_dates ?? [], [$date]))]);
        $this->events()->where('service_date', $date)->update(['is_exception' => false]);
    }

    public function auditLabel(): string
    {
        return 'Service '.$this->name;
    }
}
