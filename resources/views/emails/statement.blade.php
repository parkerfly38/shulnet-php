<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body style="margin: 0 auto; max-width: 640px; padding: 20px; font-family: Arial, sans-serif; font-size: 15px; line-height: 1.6; color: #111;">
    <p>Dear {{ $firstName ?: 'Friend' }},</p>
    <p>Your {{ $what }} from {{ $organization }} is attached.</p>
    @if ($isMember)
        <p>You can also download statements from the <a href="{{ url('/member/statements') }}">member portal</a>.</p>
    @endif
    <p>If you have a question about it, please contact the synagogue office.</p>
    <p>{{ $organization }}</p>
</body>
</html>
