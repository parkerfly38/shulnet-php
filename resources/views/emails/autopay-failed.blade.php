@inject('settingsService', 'App\Services\SettingsService')
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your automatic payment did not go through</title>
</head>
<body style="margin: 0 auto; max-width: 600px; padding: 20px; font-family: Arial, sans-serif; color: #111827;">
    <h2 style="margin-top: 0;">{{ $settingsService->organizationName() }}</h2>
    <p>Dear {{ $invoice->member->first_name }} {{ $invoice->member->last_name }},</p>
    <p>We could not collect your automatic payment for invoice {{ $invoice->invoice_number }}, and autopay will not try it again. The balance is <strong>${{ number_format($invoice->balance, 2) }}</strong>.</p>
    <p>Reason: {{ $reason }}</p>
    <p style="margin-top: 20px;"><a href="{{ url('/member/invoices/'.$invoice->id) }}" style="color: #2563eb;">View and pay the invoice</a></p>
    <p>Autopay is still on for your other invoices. If your card or bank account has changed, please update it under <a href="{{ url('/member/payment-methods') }}" style="color: #2563eb;">Payment Methods</a>.</p>
    <p>If you have any questions, please contact the office.</p>
</body>
</html>
