@inject('settingsService', 'App\Services\SettingsService')
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment receipt</title>
</head>
<body style="margin: 0 auto; max-width: 600px; padding: 20px; font-family: Arial, sans-serif; color: #111827;">
    <h2 style="margin-top: 0;">{{ $settingsService->organizationName() }}</h2>
    <p>Dear {{ $payment->member->first_name }} {{ $payment->member->last_name }},</p>
    <p>Thank you. Your automatic payment went through.</p>
    <table style="width: 100%; border-collapse: collapse;">
        <tr><td style="padding: 6px 0; color: #6b7280;">Amount paid</td><td style="padding: 6px 0;"><strong>${{ number_format((float) $payment->amount, 2) }}</strong></td></tr>
        <tr><td style="padding: 6px 0; color: #6b7280;">Date</td><td style="padding: 6px 0;">{{ $payment->paid_at->format('F j, Y') }}</td></tr>
        <tr><td style="padding: 6px 0; color: #6b7280;">Invoice</td><td style="padding: 6px 0;">{{ $payment->invoice->invoice_number }}</td></tr>
        <tr><td style="padding: 6px 0; color: #6b7280;">For</td><td style="padding: 6px 0;">{{ $payment->invoice->items->pluck('description')->implode(', ') }}</td></tr>
        <tr><td style="padding: 6px 0; color: #6b7280;">Paid with</td><td style="padding: 6px 0;">{{ $payment->payment_details['method'] ?? 'Saved payment method' }}</td></tr>
        <tr><td style="padding: 6px 0; color: #6b7280;">Reference</td><td style="padding: 6px 0;">{{ $payment->transaction_id }}</td></tr>
        <tr><td style="padding: 6px 0; color: #6b7280;">Balance left on invoice</td><td style="padding: 6px 0;">${{ number_format(max(0, $payment->invoice->balance), 2) }}</td></tr>
    </table>
    <p style="margin-top: 20px;"><a href="{{ url('/member/invoices/'.$payment->invoice_id) }}" style="color: #2563eb;">View the invoice</a></p>
    <p style="margin-top: 20px; color: #6b7280; font-size: 12px;">You are on autopay. You can change your payment method or turn autopay off under <a href="{{ url('/member/payment-methods') }}" style="color: #2563eb;">Payment Methods</a>.</p>
</body>
</html>
