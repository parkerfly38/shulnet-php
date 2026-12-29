@php
    $locale = app()->getLocale();
    $when = function ($event) use ($locale) {
        $start = \Carbon\Carbon::parse($event->event_start)->locale($locale);
        $end = $event->event_end ? \Carbon\Carbon::parse($event->event_end)->locale($locale) : null;
        if ($event->all_day) {
            return $end && ! $end->isSameDay($start)
                ? $start->isoFormat('ddd, MMM D').' – '.$end->isoFormat('ddd, MMM D')
                : $start->isoFormat('ddd, MMM D');
        }

        return $start->isoFormat('ddd, MMM D · LT').($end && $end->isSameDay($start) ? ' – '.$end->isoFormat('LT') : '');
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ in_array($locale, ['he', 'ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; color: #111827; background: transparent; }
        .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; background: #fff; }
        h2 { margin: 0 0 10px; font-size: 18px; }
        ul { list-style: none; margin: 0; padding: 0; }
        li { padding: 10px 0; border-top: 1px solid #f3f4f6; }
        li:first-child { border-top: 0; padding-top: 0; }
        a.event { color: #1e40af; font-weight: 600; text-decoration: none; }
        a.event:hover { text-decoration: underline; }
        .when, .where { font-size: 13px; color: #4b5563; margin-top: 2px; }
        .empty { color: #6b7280; font-size: 14px; }
        a.all { display: block; text-align: center; margin-top: 14px; padding: 8px; border-radius: 8px; background: #1e40af; color: #fff; text-decoration: none; font-weight: 600; font-size: 14px; }
    </style>
</head>
<body>
    <div class="card" role="region" aria-label="{{ $title }}">
        <h2>{{ __('Upcoming events') }}</h2>
        @if ($events->isEmpty())
            <p class="empty">{{ __('No upcoming events.') }}</p>
        @else
            <ul>
                @foreach ($events as $event)
                    <li>
                        <a class="event" href="{{ route('public-calendar.event', $event) }}" target="_top">{{ $event->name }}</a>
                        <div class="when">{{ $when($event) }}</div>
                        @if ($event->location)<div class="where">{{ $event->location }}</div>@endif
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="all" href="{{ $calendarUrl }}" target="_top">{{ __('See the full calendar') }}</a>
    </div>
</body>
</html>
