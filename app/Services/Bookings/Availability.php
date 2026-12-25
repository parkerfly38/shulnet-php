<?php

namespace App\Services\Bookings;

use App\Models\BookableResource;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;

/**
 * Whether a resource's rules let a member ask for a time. The office isn't held to them.
 * Other bookings are not looked at here; see Bookings.
 */
class Availability
{
    /** The wall-clock time where the synagogue is, comparable to booking times. */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(ICalendar::timezone())->format('Y-m-d H:i:s'));
    }

    /** Why the time isn't allowed, or null if it is. */
    public function problem(BookableResource $resource, CarbonImmutable $start, CarbonImmutable $end): ?string
    {
        $now = self::now();

        return match (true) {
            $end->lte($start) => __('The end must be after the start.'),
            $start->lte($now) => __('Choose a time that hasn\'t passed.'),
            $start->startOfDay()->lt($now->startOfDay()->addDays($resource->notice_days)) => __('This needs to be requested at least :count days ahead.', ['count' => $resource->notice_days]),
            $resource->advance_days !== null && $start->startOfDay()->gt($now->startOfDay()->addDays($resource->advance_days)) => __('This can\'t be requested more than :count days ahead.', ['count' => $resource->advance_days]),
            ! $resource->allows_overnight && ! $start->isSameDay($end) => __('This has to start and end on the same day.'),
            ! $this->isOpen($resource, $start) || ! $this->isOpen($resource, $end) => __('That is outside the available hours. Choose a start and end within the hours shown.'),
            $resource->max_hours !== null && $start->addHours($resource->max_hours)->lt($end) => __('This can be booked for at most :count hours.', ['count' => $resource->max_hours]),
            default => null,
        };
    }

    /** Overnight bookings only have to start and end in open hours, such as picking up and returning an item. */
    private function isOpen(BookableResource $resource, CarbonImmutable $at): bool
    {
        $hours = $resource->weekly_hours[$at->dayOfWeek] ?? null;

        return $hours && $at->format('H:i') >= $hours['from'] && $at->format('H:i') <= $hours['to'];
    }
}
