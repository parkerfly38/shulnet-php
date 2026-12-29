<?php

namespace App\Services\Events;

use App\Models\Event;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds RFC 5545 calendar feeds from events.
 *
 * Event times are wall-clock times in the site time zone (Settings → Time Zone). Feeds give them in UTC,
 * so no VTIMEZONE block is needed and every calendar app shows the right local time.
 * Each occurrence of a recurring event is its own VEVENT with its own UID, so editing one occurrence or
 * the whole series simply changes those VEVENTs; LAST-MODIFIED and SEQUENCE tell subscribers what changed.
 */
class ICalendar
{
    public static function timezone(): string
    {
        $tz = (string) Setting::get('site_timezone', '');

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : (config('app.timezone') ?: 'UTC');
    }

    /**
     * @param  Collection<int, Event>  $events
     * @param  callable(Event): ?string|null  $url  link for each event, or null for none
     * @param  iterable<AllDayEntry>  $days  dates to add that are not Events
     */
    public function build(string $name, Collection $events, ?callable $url = null, ?string $description = null, iterable $days = []): string
    {
        $tz = self::timezone();

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//ShulNet//Calendar//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::escape($name),
            'X-WR-TIMEZONE:'.$tz,
            'REFRESH-INTERVAL;VALUE=DURATION:PT1H',
            'X-PUBLISHED-TTL:PT1H',
        ];

        if ($description) {
            $lines[] = 'X-WR-CALDESC:'.self::escape($description);
        }

        foreach ($events as $event) {
            array_push($lines, ...$this->vevent($event, $tz, $url ? $url($event) : null));
        }

        foreach ($days as $day) {
            array_push($lines, ...$this->allDay($day));
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
    }

    private function allDay(AllDayEntry $entry): array
    {
        $modified = $entry->modified->utc()->format('Ymd\THis\Z');

        return array_values(array_filter([
            'BEGIN:VEVENT',
            'UID:'.$entry->uid.'@'.self::host(),
            'DTSTAMP:'.$modified,
            'LAST-MODIFIED:'.$modified,
            'DTSTART;VALUE=DATE:'.$entry->date->format('Ymd'),
            'DTEND;VALUE=DATE:'.$entry->date->addDay()->format('Ymd'),
            'SUMMARY:'.self::escape($entry->title),
            $entry->description ? 'DESCRIPTION:'.self::escape($entry->description) : null,
            'STATUS:CONFIRMED',
            // A birthday or yahrzeit doesn't make the day busy.
            'TRANSP:TRANSPARENT',
            'END:VEVENT',
        ]));
    }

    private static function host(): string
    {
        return parse_url(config('app.url'), PHP_URL_HOST) ?: 'shulnet';
    }

    private function vevent(Event $event, string $tz, ?string $url): array
    {
        $start = Carbon::parse($event->event_start, $tz);
        $end = $event->event_end ? Carbon::parse($event->event_end, $tz) : null;
        $modified = Carbon::parse($event->updated_at ?? $event->created_at ?? now())->utc();

        $lines = [
            'BEGIN:VEVENT',
            'UID:event-'.$event->id.'@'.self::host(),
            'DTSTAMP:'.$modified->format('Ymd\THis\Z'),
            'LAST-MODIFIED:'.$modified->format('Ymd\THis\Z'),
            // Increases with every edit, which some clients need to notice a change.
            'SEQUENCE:'.max(0, $modified->timestamp - Carbon::parse($event->created_at ?? $modified)->timestamp),
        ];

        if ($event->all_day) {
            $lastDay = ($end && $end->gte($start)) ? $end : $start;
            $lines[] = 'DTSTART;VALUE=DATE:'.$start->format('Ymd');
            // DTEND of an all-day event is the day after the last day.
            $lines[] = 'DTEND;VALUE=DATE:'.$lastDay->copy()->startOfDay()->addDay()->format('Ymd');
        } else {
            $lines[] = 'DTSTART:'.$start->copy()->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.(($end && $end->gt($start)) ? $end : $start->copy()->addHour())->utc()->format('Ymd\THis\Z');
        }

        $lines[] = 'SUMMARY:'.self::escape($event->name);

        $description = trim(implode("\n\n", array_filter([
            $event->tagline,
            $event->description ? trim(strip_tags($event->description)) : null,
            $url,
        ])));
        if ($description !== '') {
            $lines[] = 'DESCRIPTION:'.self::escape($description);
        }

        if ($event->location) {
            $lines[] = 'LOCATION:'.self::escape($event->location);
        }
        if ($url) {
            $lines[] = 'URL:'.self::escape($url);
        }
        if ($event->calendar?->name) {
            $lines[] = 'CATEGORIES:'.self::escape($event->calendar->name);
        }

        $lines[] = 'STATUS:CONFIRMED';
        $lines[] = 'TRANSP:OPAQUE';
        $lines[] = 'END:VEVENT';

        return $lines;
    }

    /** Escape a TEXT value (RFC 5545 §3.3.11). */
    public static function escape(?string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $text);
    }

    /** Fold a content line at 75 octets without splitting a UTF-8 character (RFC 5545 §3.1). */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }

        $out = [];
        $current = '';
        $limit = 75;

        foreach (mb_str_split($line) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out[] = $current;
                $current = '';
                $limit = 74; // continuation lines begin with a space
            }
            $current .= $char;
        }
        $out[] = $current;

        return implode("\r\n ", $out);
    }
}
