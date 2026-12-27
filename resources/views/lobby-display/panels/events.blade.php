<h2>{{ __('Upcoming Events') }}</h2>
<table>
    @foreach ($slide['events'] as $event)
        <tr>
            <td>
                <span dir="auto">{{ $event['name'] }}</span>
                @if ($event['location'])<div class="small soft">{{ $event['location'] }}</div>@endif
            </td>
            <td class="time">{{ $date($event['starts_at'], 'ddd, MMM D') }}@unless ($event['all_day']) · {{ $clock($event['starts_at']) }}@endunless</td>
        </tr>
    @endforeach
</table>
