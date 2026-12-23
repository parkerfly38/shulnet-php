@php
    $locale = app()->getLocale();
    $time = fn (?string $value) => $value ? \Carbon\Carbon::parse($value)->locale($locale)->isoFormat('LT') : '—';
    $date = fn (string $value) => \Carbon\Carbon::parse($value)->locale($locale)->isoFormat('ddd, MMM D');
    $name = fn (array $item) => $locale === 'he' ? $item['hebrew'] : $item['name'];
    $shabbat = $calendar['shabbat'];
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ in_array($locale, ['he', 'ar'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Zmanim') }} – {{ $title }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif; color: #111827; background: transparent; }
        .card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 16px; background: #fff; }
        h2 { margin: 0; font-size: 18px; }
        h3 { margin: 16px 0 6px; font-size: 15px; }
        p { margin: 2px 0; font-size: 13px; color: #4b5563; }
        p.holiday { color: #1e40af; font-weight: 600; }
        dl { margin: 0; font-size: 14px; }
        dl div { display: flex; justify-content: space-between; gap: 12px; padding: 5px 0; border-top: 1px solid #f3f4f6; }
        dl div:first-child { border-top: 0; }
        dd { margin: 0; font-weight: 600; white-space: nowrap; }
    </style>
</head>
<body>
    <div class="card" role="region" aria-label="{{ __('Zmanim') }}">
        <h2>{{ $title }}</h2>
        <p>{{ $date($calendar['date']) }} · {{ $calendar['hebrew_date'] }}</p>
        @foreach ($calendar['holidays'] as $holiday)
            <p class="holiday">{{ $name($holiday) }}</p>
        @endforeach
        @if ($calendar['date'] !== $shabbat['date'] && $calendar['candle_lighting'])
            <p>{{ __('Candle lighting') }}: {{ $time($calendar['candle_lighting']) }}</p>
        @endif
        @if ($calendar['date'] !== $shabbat['date'] && $calendar['havdalah'])
            <p>{{ __('Havdalah') }}: {{ $time($calendar['havdalah']) }}</p>
        @endif

        <h3>{{ __('Shabbat') }}{{ $shabbat['parsha'] ? ' '.$name($shabbat['parsha']) : '' }}</h3>
        <p>{{ $date($shabbat['date']) }}</p>
        @foreach ($shabbat['holidays'] as $holiday)
            <p class="holiday">{{ $name($holiday) }}</p>
        @endforeach
        @if ($calendar['has_location'])
            <dl>
                <div><dt>{{ __('Candle lighting') }}</dt><dd>{{ $time($shabbat['candle_lighting']) }}</dd></div>
                @if ($shabbat['havdalah'])
                    <div><dt>{{ __('Havdalah') }}</dt><dd>{{ $time($shabbat['havdalah']) }}</dd></div>
                @endif
            </dl>

            <h3>{{ __("Today's zmanim") }}</h3>
            <dl>
                @foreach ($calendar['zmanim'] as $zman)
                    <div><dt>{{ __($zman['name']) }}</dt><dd>{{ $time($zman['time']) }}</dd></div>
                @endforeach
            </dl>
        @endif
    </div>
</body>
</html>
