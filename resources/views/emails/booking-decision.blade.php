<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $booking->resource->name }}</title>
</head>
<body style="margin: 0 auto; max-width: 600px; padding: 20px; font-family: Arial, sans-serif; color: #111827;">
    <p>Dear {{ $member->first_name }},</p>
    <p>Your booking has been <strong>{{ $booking->status }}</strong>:</p>
    <p>
        <strong>{{ $booking->resource->name }}</strong> ({{ $booking->title }})<br>
        {{ $booking->when() }}
    </p>
    @if ($booking->office_note)
        <p style="white-space: pre-line;">{{ $booking->office_note }}</p>
    @endif
    @if ($invoice)
        <p>The fee is ${{ number_format((float) $booking->fee, 2) }}, on invoice {{ $invoice->invoice_number }}, due {{ $invoice->due_date->format('F j, Y') }}.</p>
    @endif
    <p style="margin-top: 20px;"><a href="{{ $url }}" style="color: #2563eb;">See your bookings</a></p>
    <p>{{ $organization }}</p>
</body>
</html>
