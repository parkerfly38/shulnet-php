<h2>{{ __('Service times') }}</h2>
<table class="days">
    <tr>
        @foreach ($slide['days'] as $day)
            <td>
                <b class="accent">{{ $day['date'] === $today['date'] ? __('Today') : $date($day['date'], 'dddd') }}</b>
                <div class="small soft">{{ $date($day['date'], 'MMM D') }}</div>
                @if ($titles = collect($day['holidays'])->push($day['parsha'])->filter()->map($name)->implode(' · '))
                    <div class="small accent">{{ $titles }}</div>
                @endif
                @foreach ($day['entries'] as $entry)
                    <div class="entry">
                        <b>{{ $entry['starts_at'] ? $clock($entry['starts_at']) : __('All day') }}</b>
                        {{ $entry['kind'] === 'event' ? $entry['name'] : ($entry['kind'] === 'havdalah' ? __('Havdalah') : __('Candle lighting')) }}
                        @if (! empty($entry['location']))
                            <div class="small soft">{{ $entry['location'] }}</div>
                        @endif
                    </div>
                @endforeach
            </td>
        @endforeach
        {{-- Keeps the columns of a short last slide as wide as the others --}}
        @for ($blank = count($slide['days']); $blank < 4; $blank++)
            <td></td>
        @endfor
    </tr>
</table>
