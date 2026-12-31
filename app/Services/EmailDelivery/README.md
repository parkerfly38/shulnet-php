# Email delivery (`App\Services\EmailDelivery`)

What became of campaign emails, and which addresses bounce (issue #96).

| Class | Does |
|---|---|
| `CampaignSender` | Sends one campaign email to its confirmed subscribers, with one `email_deliveries` row each |
| `CampaignStats` | Counts for the campaign page and the report |
| `Bounces` | The addresses that don't work: `add()`, `clear()`, `find()`, `among()` |
| `SkipBouncedAddresses` | Runs before every email the app sends, and refuses bounced addresses |
| `ProviderReports` | What a provider's webhook must do: check the signature, and turn the request into `DeliveryReport`s |
| `MailgunReports`, `SendGridReports` | The only classes that know those formats |
| `ReportRecorder` | Applies a `DeliveryReport`, whichever provider it came from |
| `DeliverySettings` | Reads the webhook keys and the tracking choice from Email Settings |

Webhook: `EmailWebhookController`, `/webhooks/email/{mailgun|sendgrid}`. Unsigned requests are refused.
Screens: the campaign page, its report for each email (`EmailReportController`), the note on the member page
(`EmailBounceController`), and Email Settings.

To add a provider, write a `ProviderReports` class and list it in `DeliverySettings::PROVIDERS`. The provider must
return the `delivery` metadata that `CampaignMail` sends.

## Rules

- A bounce is about the address, not the member. Giving the member a new address is enough to email them again.
- Only a permanent failure that blames the address counts as a bounce. Full mailboxes, spam blocks and unsubscribes at
  the provider show as "failed" and flag nobody. When Mailgun's reason is unclear, it isn't counted as a bounce.
- Bounces are recorded for all mail the provider reports on. The statistics are only for campaign emails.
- A bounced address gets no email of any kind, except account emails such as password resets. An email to
  several people still goes to the others. If nobody is left, sending throws `BouncedAddressException`, so callers
  log it as failed like any other mail error.
- Providers keep their own bounce list. After the office clears an address here, it must also be removed there, or the
  next email bounces again.
- Reports can come late, twice and out of order. "Delivered" never replaces "bounced".
- A spam complaint unsubscribes the member from that campaign only.
- Opens and clicks are tracked by the provider, only for campaigns, and only when turned on in Email Settings. When off,
  each campaign email tells the provider not to track it, whatever the account's default.
- Sending again after an interruption skips everyone who already has a row, unless their email failed to send.
