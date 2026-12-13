<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'he' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ __('Fundraising emails') }} - {{ $organization }}</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f8f9fa; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .box { background: #fff; padding: 36px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.1); max-width: 480px; text-align: center; }
        h1 { color: #1f2937; font-size: 22px; margin: 0 0 12px; }
        p { color: #4b5563; line-height: 1.6; }
        .email { font-weight: bold; color: #1f2937; }
        button { border: 0; border-radius: 6px; padding: 11px 20px; font-size: 15px; cursor: pointer; margin-top: 12px; }
        .primary { background: #1e40af; color: #fff; }
        .link { background: none; color: #1e40af; text-decoration: underline; padding: 6px; }
        .small { font-size: 13px; color: #6b7280; margin-top: 24px; }
    </style>
</head>
<body>
    <div class="box">
        @if ($state === 'confirm')
            <h1>{{ __('Stop fundraising appeals?') }}</h1>
            <p>{!! __(':organization will stop sending fundraising appeals to :email.', ['organization' => e($organization), 'email' => '<span class="email">'.e($email).'</span>']) !!}</p>
            <form method="POST" action="{{ route('fundraising.unsubscribe.store', ['token' => $token]) }}">
                <button type="submit" class="primary">{{ __('Unsubscribe') }}</button>
            </form>
        @elseif ($state === 'done')
            <h1>{{ __('You are unsubscribed') }}</h1>
            <p>{!! __(':email will no longer get fundraising appeals from :organization.', ['organization' => e($organization), 'email' => '<span class="email">'.e($email).'</span>']) !!}</p>
            <p class="small">{{ __('You will still get receipts and thank-you letters for your own gifts, and reminders about pledges you have made.') }}</p>
            <form method="POST" action="{{ route('fundraising.unsubscribe.resubscribe', ['token' => $token]) }}">
                <button type="submit" class="link">{{ __('Changed your mind? Resubscribe') }}</button>
            </form>
        @else
            <h1>{{ __('You are subscribed again') }}</h1>
            <p>{!! __(':email will get fundraising appeals from :organization again.', ['organization' => e($organization), 'email' => '<span class="email">'.e($email).'</span>']) !!}</p>
        @endif
    </div>
</body>
</html>
