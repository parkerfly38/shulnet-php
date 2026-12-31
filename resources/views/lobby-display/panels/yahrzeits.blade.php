<h2>{{ __("This week's yahrzeits") }}</h2>
<table>
    @foreach ($slide['people'] as $person)
        <tr>
            <td><span dir="auto">{{ $person['name'] }}</span> @if ($person['hebrew_name'])<span class="soft" dir="auto">{{ $person['hebrew_name'] }}</span>@endif</td>
            <td class="time">{{ $date($person['date'], 'ddd, MMM D') }} <span class="small soft" dir="ltr">{{ $person['hebrew_date'] }}</span></td>
        </tr>
    @endforeach
</table>
<p class="below small soft">{{ __('Each yahrzeit begins the evening before.') }}</p>
