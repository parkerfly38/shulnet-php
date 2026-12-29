{{-- The week as a table, for the email and the printed sheet. Styles are inline because mail apps drop style sheets.
     $days is App\Services\WorshipSchedule\WeeklySchedule::from(). --}}
@php
    $locale = app()->getLocale();
    $end = $locale === 'he' ? 'left' : 'right';
    $time = fn (string $value) => \Carbon\Carbon::parse($value)->locale($locale)->isoFormat('LT');
    $name = fn (array $item) => $locale === 'he' ? $item['hebrew'] : $item['name'];
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse; font-size: 15px;">
    @foreach ($days as $day)
        <tr style="page-break-inside: avoid;">
            <td valign="top" width="42%" style="padding: 10px 0; border-top: 1px solid #d1d5db;">
                <strong>{{ \Carbon\Carbon::parse($day['date'])->locale($locale)->isoFormat('dddd, MMMM D') }}</strong><br>
                <span style="font-size: 13px; color: #4b5563;">{{ $day['hebrew_date'] }}</span>
                @if ($day['parsha'])
                    <br><span style="font-size: 13px; font-weight: bold; color: #1e40af;">{{ __('Parsha') }}: {{ $name($day['parsha']) }}</span>
                @endif
                @foreach ($day['holidays'] as $holiday)
                    <br><span style="font-size: 13px; font-weight: bold; color: #1e40af;">{{ $name($holiday) }}</span>
                @endforeach
            </td>
            <td valign="top" style="padding: 10px 0; border-top: 1px solid #d1d5db;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size: 15px;">
                    @foreach ($day['entries'] as $entry)
                        @if ($entry['kind'] === 'event')
                            <tr>
                                <td valign="top" style="padding: 1px 0;">{{ $entry['name'] }}@if ($entry['location'])<br><span style="font-size: 12px; color: #4b5563;">{{ $entry['location'] }}</span>@endif</td>
                                <td valign="top" align="{{ $end }}" style="padding: 1px 0; white-space: nowrap;"><strong>{{ $entry['starts_at'] ? $time($entry['starts_at']) : __('All day') }}</strong></td>
                            </tr>
                        @else
                            <tr>
                                <td style="padding: 1px 0; font-style: italic;">{{ $entry['kind'] === 'havdalah' ? __('Havdalah') : __('Candle lighting') }}</td>
                                <td align="{{ $end }}" style="padding: 1px 0; white-space: nowrap; font-style: italic;">{{ $time($entry['starts_at']) }}</td>
                            </tr>
                        @endif
                    @endforeach
                </table>
            </td>
        </tr>
    @endforeach
</table>
