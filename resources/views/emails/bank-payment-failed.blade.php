<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin: 0 auto; max-width: 600px; padding: 20px; font-family: Arial, sans-serif; color: #111827;">
    <h2 style="margin-top: 0;">{{ $subjectLine }}</h2>
    @foreach ($lines as $line)
        <p style="margin: 6px 0;">{{ $line }}</p>
    @endforeach
    <p style="margin-top: 20px;"><a href="{{ $url }}" style="color: #2563eb;">Open it in ShulNET</a></p>
    <p style="margin-top: 20px; color: #6b7280; font-size: 12px;">Sent automatically by ShulNET when a bank payment fails.</p>
</body>
</html>
