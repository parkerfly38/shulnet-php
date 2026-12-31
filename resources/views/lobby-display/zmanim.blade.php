{{-- Today's times and this Shabbat's, in one or two columns --}}
@php($times = array_values(array_filter($today['zmanim'], fn ($zman) => $zman['time'] !== null)))
@foreach (array_chunk($times, max(1, (int) ceil(count($times) / $columns))) as $column)
    <div class="{{ $columns > 1 ? 'half' : '' }}">
        <table>
            @foreach ($column as $zman)
                <tr><td>{{ __($zman['name']) }}</td><td class="time">{{ $clock($zman['time']) }}</td></tr>
            @endforeach
        </table>
    </div>
@endforeach
<div class="below accent">
    @if ($today['date'] !== $shabbat['date'] && $today['candle_lighting'] && $today['candle_lighting'] !== $shabbat['candle_lighting'])
        <p>{{ __('Candle lighting') }}: <b>{{ $clock($today['candle_lighting']) }}</b></p>
    @endif
    @if ($today['date'] !== $shabbat['date'] && $today['havdalah'])
        <p>{{ __('Havdalah') }}: <b>{{ $clock($today['havdalah']) }}</b></p>
    @endif
    <p>
        {{ __('Shabbat') }}@if ($shabbat['candle_lighting']) · {{ __('Candle lighting') }} <b>{{ $clock($shabbat['candle_lighting']) }}</b>@endif
        @if ($shabbat['havdalah']) · {{ __('Havdalah') }} <b>{{ $clock($shabbat['havdalah']) }}</b>@endif
    </p>
</div>
