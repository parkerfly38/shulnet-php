<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ app()->getLocale() === 'he' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ __('Unsubscribe') }} - {{ $organization }}</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f8f9fa; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; padding: 20px; }
        .box { background: #fff; padding: 36px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.1); max-width: 480px; text-align: center; }
        h1 { color: #1f2937; font-size: 22px; margin: 0 0 12px; }
        p { color: #4b5563; line-height: 1.6; }
        .email, .campaign { font-weight: bold; color: #1f2937; }
        button { border: 0; border-radius: 6px; padding: 11px 20px; font-size: 15px; cursor: pointer; margin-top: 12px; }
        .primary { background: #6b46c1; color: #fff; }
        .link { background: none; color: #6b46c1; text-decoration: underline; padding: 6px; }
    </style>
</head>
<body>
    <div class="box">
        @if ($state === 'legacy')
            <h1>{{ __('This unsubscribe link has expired') }}</h1>
            <p>{{ __('To unsubscribe, use the unsubscribe link at the bottom of a newer email from us, or contact :organization and ask to be removed.', ['organization' => $organization]) }}</p>
        @else
            @php
                $email = '<span class="email">'.e($email).'</span>';
                $campaignName = '<span class="campaign">'.e($campaign->name).'</span>';
            @endphp
            @if ($state === 'confirm')
                <h1>{{ __('Unsubscribe from this mailing list?') }}</h1>
                <p>{!! __(':email will stop getting :campaign emails from :organization.', ['email' => $email, 'campaign' => $campaignName, 'organization' => e($organization)]) !!}</p>
                <form method="POST" action="{{ route('campaigns.unsubscribe.store', ['token' => $token]) }}">
                    <button type="submit" class="primary">{{ __('Unsubscribe') }}</button>
                </form>
            @elseif ($state === 'done')
                <h1>{{ __('You are unsubscribed') }}</h1>
                <p>{!! __(':email will no longer get :campaign emails from :organization.', ['email' => $email, 'campaign' => $campaignName, 'organization' => e($organization)]) !!}</p>
                <form method="POST" action="{{ route('campaigns.unsubscribe.resubscribe', ['token' => $token]) }}">
                    <button type="submit" class="link">{{ __('Changed your mind? Resubscribe') }}</button>
                </form>
            @else
                <h1>{{ __('You are subscribed again') }}</h1>
                <p>{!! __(':email will get :campaign emails from :organization again.', ['email' => $email, 'campaign' => $campaignName, 'organization' => e($organization)]) !!}</p>
            @endif
        @endif
    </div>
</body>
</html>
