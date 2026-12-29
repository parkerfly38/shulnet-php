<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $form->name }}</title>
</head>
<body style="margin: 0 auto; max-width: 600px; padding: 20px; font-family: Arial, sans-serif; color: #111827;">
    <p>Dear {{ $member->first_name }},</p>
    <p>Thank you for signing up for <strong>{{ $form->name }}</strong>. This is a reminder of what you signed up for:</p>
    <ul>
        @foreach ($slots as $slot)
            <li style="margin: 6px 0;"><strong>{{ $slot->label }}</strong>, {{ $slot->when() }}</li>
        @endforeach
    </ul>
    @if ($form->description)
        <p style="white-space: pre-line;">{{ $form->description }}</p>
    @endif
    <p style="margin-top: 20px;"><a href="{{ $url }}" style="color: #2563eb;">See your sign-ups</a></p>
    <p>{{ $organization }}</p>
</body>
</html>
