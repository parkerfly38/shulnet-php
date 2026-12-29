<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'he' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="font-family: Arial, sans-serif; line-height: 1.5; color: #111827; max-width: 600px; margin: 0 auto; padding: 20px;">
    <h1 style="font-size: 20px; margin: 0;">{{ $organization }}</h1>
    <p style="margin: 2px 0 16px; color: #4b5563;">{{ __('Weekly service schedule') }}</p>
    @include('service-schedule.week')
    <p style="margin-top: 24px; padding-top: 12px; border-top: 1px solid #d1d5db; font-size: 12px; color: #6b7280;">
        {{ __('You get this email because you are a member of :organization.', ['organization' => $organization]) }}
        <a href="{{ $unsubscribeUrl }}" style="color: #6b7280;">{{ __('Unsubscribe') }}</a>
    </p>
</body>
</html>
