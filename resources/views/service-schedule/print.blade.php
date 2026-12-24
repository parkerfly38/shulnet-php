<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'he' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Weekly service schedule') }} - {{ $organization }}</title>
    <style>
        @page { margin: 0.6in; }
        body { font-family: Arial, sans-serif; color: #111827; max-width: 720px; margin: 0 auto; padding: 20px; }
        h1 { font-size: 26px; margin: 0; text-align: center; }
        .subtitle { text-align: center; margin: 4px 0 20px; color: #4b5563; }
        .no-print { text-align: center; margin-bottom: 20px; }
        button { padding: 10px 20px; font-size: 15px; cursor: pointer; background: #1e40af; color: #fff; border: 0; border-radius: 6px; }
        @media print { .no-print { display: none; } body { padding: 0; } }
    </style>
</head>
<body>
    <div class="no-print"><button onclick="window.print()">{{ __('Print') }}</button></div>
    <h1>{{ $organization }}</h1>
    <p class="subtitle">{{ __('Weekly service schedule') }}</p>
    @include('service-schedule.week')
</body>
</html>
