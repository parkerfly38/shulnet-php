<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'he' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Member Directory') }} - {{ $organization }}</title>
    <style>
        @page { margin: 0.6in; }
        body { font-family: Arial, sans-serif; font-size: 13px; line-height: 1.4; color: #111827; max-width: 760px; margin: 0 auto; padding: 20px; }
        h1 { font-size: 26px; margin: 0; text-align: center; }
        .subtitle { text-align: center; margin: 4px 0 20px; color: #4b5563; }
        .entries { columns: 2; column-gap: 32px; }
        .entry { break-inside: avoid; margin-bottom: 14px; overflow-wrap: anywhere; }
        .name { font-weight: bold; font-size: 14px; }
        .no-print { text-align: center; margin-bottom: 20px; }
        button { padding: 10px 20px; font-size: 15px; cursor: pointer; background: #1e40af; color: #fff; border: 0; border-radius: 6px; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button onclick="window.print()">{{ __('Print') }}</button></div>
    <h1>{{ $organization }}</h1>
    <p class="subtitle">{{ __('Member Directory') }} · {{ now()->locale(app()->getLocale())->isoFormat('LL') }}<br>{{ __('For members only. Please do not share it.') }}</p>
    @if ($entries->isEmpty())
        <p class="subtitle">{{ __('Nobody is listed.') }}</p>
    @endif
    <div class="entries">
        @foreach ($entries as $entry)
            <div class="entry">
                <div class="name"><bdi>{{ $entry['last_name'] }}, {{ $entry['first_name'] }}</bdi></div>
                @if ($entry['household'])
                    <div>{{ __('Household') }}: @foreach ($entry['household'] as $name)<bdi>{{ $name }}</bdi>{{ $loop->last ? '' : ', ' }}@endforeach</div>
                @endif
                @foreach (array_filter([$entry['phone1'], $entry['phone2'], $entry['email'], ...$entry['address']]) as $line)
                    <div><bdi>{{ $line }}</bdi></div>
                @endforeach
            </div>
        @endforeach
    </div>
</body>
</html>
