@php
    $locale = app()->getLocale();
    $clock = fn (?string $value) => $value ? \Carbon\Carbon::parse($value)->locale($locale)->isoFormat('LT') : '';
    $date = fn (string $value, string $format = 'dddd, MMMM D') => \Carbon\Carbon::parse($value)->locale($locale)->isoFormat($format);
    $name = fn (array $item) => $locale === 'he' ? $item['hebrew'] : $item['name'];
    $hours = str_contains(\Carbon\Carbon::now()->locale($locale)->getIsoFormats()['LT'], 'h') ? 12 : 24;
    $shabbat = $today['shabbat'];
    // The synagogue's clock time as if it were UTC, so that the TV's own time zone doesn't matter.
    $wall = $now->getTimestamp() + $now->getOffset();
@endphp
<div id="content" data-wall="{{ $wall }}" data-seconds="{{ $seconds }}" data-build="{{ config('app.version') }} {{ $locale }}">
    <div class="top">
        <div id="clock" class="clock" dir="ltr" data-hours="{{ $hours }}">{{ $now->format($hours === 12 ? 'g:i' : 'G:i') }}</div>
        <h1 class="name">{{ $organization }}</h1>
        <p>{{ $date($today['date']) }} <span class="soft">· <span dir="ltr">{{ $today['hebrew_date'] }}</span></span></p>
        <p class="accent">
            {{ collect($today['holidays'])->map($name)
                ->when($shabbat['parsha'], fn ($line) => $line->push(__('Shabbat').' '.$name($shabbat['parsha'])))
                ->unique()->implode(' · ') }}
        </p>
    </div>
    @if ($side)
        <div id="side" class="side">
            <h2>{{ __("Today's zmanim") }}</h2>
            @include('lobby-display.zmanim', ['columns' => 1])
        </div>
    @endif
    <div class="main">
        @forelse ($slides as $slide)
            <div class="slide {{ $loop->first ? 'on' : '' }}">@include('lobby-display.panels.'.$slide['panel'])</div>
        @empty
            <div class="slide on"><h2>{{ __('Welcome') }}</h2></div>
        @endforelse
    </div>
</div>
