<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\EventSeries;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Creates and edits recurring events. Every occurrence is a real Event row, so RSVPs, ticket types
 * and Zoom meetings work per occurrence.
 *
 *  - Editing "this event" changes one occurrence and marks it an exception; later series edits leave it alone.
 *  - Editing "all events" changes the rule and every occurrence that is not an exception. Occurrences the new
 *    rule drops are deleted, unless they have RSVPs: those are kept as standalone events so no registration is lost.
 *  - Deleting one occurrence records its date as an exception date, so later series edits don't bring it back.
 */
class EventSeriesService
{
    /** Fields a series edit copies to every occurrence. Times are handled separately. */
    private const SERIES_FIELDS = [
        'calendar_id', 'name', 'tagline', 'description', 'location', 'all_day', 'members_only', 'public',
        'registration_required', 'maxrsvp', 'allow_guests', 'max_guests', 'rsvp_message', 'online', 'online_url',
    ];

    /**
     * Create a recurring event. $attributes are one event's attributes, with event_start (and event_end)
     * for the first occurrence.
     */
    public function create(array $attributes, array $rule): EventSeries
    {
        return DB::transaction(function () use ($attributes, $rule) {
            $series = EventSeries::create($this->seriesAttributes($attributes, $rule));
            $this->sync($series, $attributes, null, 0);

            return $series;
        });
    }

    /** Turn a single event into the first occurrence of a new series. */
    public function makeRecurring(Event $event, array $attributes, array $rule): EventSeries
    {
        return DB::transaction(function () use ($event, $attributes, $rule) {
            $series = EventSeries::create($this->seriesAttributes($attributes, $rule));

            $event->update($attributes + [
                'series_id' => $series->id,
                'original_start' => $series->starts_at->format('Y-m-d H:i:s'),
                'is_exception' => false,
            ]);

            $this->sync($series, $attributes, $event, 0);

            return $series;
        });
    }

    /** Edit one occurrence only. */
    public function updateOccurrence(Event $event, array $attributes): Event
    {
        $event->update($attributes + ['is_exception' => $event->series_id !== null]);

        return $event;
    }

    /**
     * Edit the whole series from one of its occurrences. Moving the edited occurrence by N days moves
     * every occurrence by N days; its new time of day and length apply to all of them.
     */
    public function updateSeries(Event $edited, array $attributes, array $rule): EventSeries
    {
        $series = $edited->series;

        return DB::transaction(function () use ($series, $edited, $attributes, $rule) {
            $newStart = Carbon::parse($attributes['event_start']);
            $oldSlot = Carbon::parse($edited->original_start ?? $edited->event_start);
            $shiftDays = (int) $oldSlot->copy()->startOfDay()->diffInDays($newStart->copy()->startOfDay(), false);

            $anchor = $series->starts_at->copy()->addDays($shiftDays)->setTime($newStart->hour, $newStart->minute, $newStart->second);

            $series->update($this->seriesAttributes(['event_start' => $anchor] + $attributes, $rule, $newStart));

            if ($shiftDays !== 0 && $series->exdates) {
                $series->update(['exdates' => array_map(fn ($d) => Carbon::parse($d)->addDays($shiftDays)->toDateString(), $series->exdates)]);
            }

            $this->sync($series, $attributes, $edited, $shiftDays);

            return $series->fresh();
        });
    }

    /** Delete one occurrence and remember its date so series edits don't recreate it. */
    public function deleteOccurrence(Event $event): void
    {
        DB::transaction(function () use ($event) {
            $series = $event->series;

            if ($series) {
                $series->addExdate(Carbon::parse($event->original_start ?? $event->event_start)->toDateString());
            }

            $event->delete();

            if ($series && ! $series->events()->exists()) {
                $series->delete();
            }
        });
    }

    /** Delete every occurrence of a series (one by one, so each Zoom meeting is removed too). */
    public function deleteSeries(EventSeries $series): void
    {
        DB::transaction(function () use ($series) {
            $series->events()->get()->each->delete();
            $series->delete();
        });
    }

    /**
     * Bring the occurrences in line with the series rule. Existing occurrences are matched to slots by
     * their original date moved by $shiftDays.
     */
    private function sync(EventSeries $series, array $attributes, ?Event $template, int $shiftDays): void
    {
        $slots = [];
        foreach (Recurrence::occurrences($series->starts_at->copy(), $series->toRule(), $series->exdates ?? []) as $slot) {
            $slots[$slot->toDateString()] = $slot;
        }

        $common = array_intersect_key($attributes, array_flip(self::SERIES_FIELDS));
        $existing = $series->events()->withCount('rsvps')->get();
        $matched = [];

        foreach ($existing as $event) {
            $key = Carbon::parse($event->original_start ?? $event->event_start)->addDays($shiftDays)->toDateString();

            if (! isset($slots[$key]) || isset($matched[$key])) {
                // The new rule has no place for this occurrence.
                if ($event->rsvps_count > 0) {
                    $event->update(['series_id' => null, 'original_start' => null, 'is_exception' => false]);
                } else {
                    $event->delete();
                }

                continue;
            }

            $matched[$key] = true;
            $slot = $slots[$key];

            if ($event->is_exception) {
                // Edited on its own: keep its details, but keep it tied to its (possibly moved) slot.
                if ($shiftDays !== 0) {
                    $event->update(['original_start' => $slot->format('Y-m-d H:i:s')]);
                }

                continue;
            }

            $event->update($common + $this->times($series, $slot));
        }

        foreach ($slots as $key => $slot) {
            if (isset($matched[$key])) {
                continue;
            }

            $event = Event::create($this->times($series, $slot) + ['series_id' => $series->id, 'is_exception' => false] + $attributes);
            $this->copyTicketTypes($template, $event);
        }
    }

    private function times(EventSeries $series, Carbon $slot): array
    {
        return [
            'event_start' => $slot->format('Y-m-d H:i:s'),
            'event_end' => $series->duration_minutes !== null ? $slot->copy()->addMinutes($series->duration_minutes)->format('Y-m-d H:i:s') : null,
            'original_start' => $slot->format('Y-m-d H:i:s'),
        ];
    }

    private function seriesAttributes(array $attributes, array $rule, ?Carbon $durationFrom = null): array
    {
        $start = Carbon::parse($attributes['event_start']);
        $from = $durationFrom ?? $start;
        $end = ! empty($attributes['event_end']) ? Carbon::parse($attributes['event_end']) : null;

        return [
            'starts_at' => $start,
            'duration_minutes' => $end ? max(0, (int) $from->diffInMinutes($end, false)) : null,
            'frequency' => $rule['frequency'],
            'interval' => max(1, (int) ($rule['interval'] ?? 1)),
            'by_day' => $rule['frequency'] === 'weekly' ? array_values($rule['by_day'] ?? []) : null,
            'monthly_mode' => $rule['frequency'] === 'monthly' ? ($rule['monthly_mode'] ?? 'day_of_month') : null,
            'until' => empty($rule['count']) ? ($rule['until'] ?? null) : null,
            'count' => $rule['count'] ?? null,
        ];
    }

    /** New occurrences get the same ticket types as the occurrence the admin edited. */
    private function copyTicketTypes(?Event $template, Event $event): void
    {
        if (! $template) {
            return;
        }

        foreach ($template->ticketTypes()->get() as $ticket) {
            $event->ticketTypes()->create($ticket->only([
                'name', 'description', 'category', 'price', 'quantity_available', 'active', 'sort_order',
            ]));
        }
    }
}
