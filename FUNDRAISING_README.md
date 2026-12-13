# Fundraising Campaigns

Appeals and campaigns: pledges, gifts, donor letters, appeals, online giving and year-end tax receipts. Staff guide: `public/user-docs/fundraising.html`.

"Campaign" here means a fundraising drive. Email newsletters are `EmailCampaign` at `/admin/campaigns`, a separate feature.

## Data model

| Table | Model | What it holds |
|-------|-------|---------------|
| `fundraising_campaigns` | `FundraisingCampaign` | Name, slug, goal, dates, status (`draft`, `active`, `closed`), fund (`gl_account_id`), comparison campaign, public page and donor wall switches, thank-you message |
| `fundraising_gift_levels` | `GiftLevel` | Named tiers such as Chai $180, used for suggested amounts and recognition |
| `donors` | `Donor` | Non-member givers: contact details only |
| `pledges` | `Pledge` | A promise: amount, schedule (`one_time`, `monthly`, `quarterly`, `annually`), installments, first due date, dedication, anonymous, status (`active`, `fulfilled`, `cancelled`) |
| `gifts` | `Gift` | Money received: amount, benefit value (goods or services the donor got), date, method, reference, links to a pledge, payment and invoice line |
| `fundraising_appeals` | `FundraisingAppeal` | Appeal emails sent, with audience and count |
| `invoice_items.pledge_id` | | Marks an invoice line as a pledge installment |

A pledge or gift belongs to a member (`member_id`) or a non-member donor (`donor_id`). The `HasGiver` trait gives both models `giver_name`, `giver_email`, `giver_key` (`m12` or `d4`) and `dedication_text`.

**Gifts are the single record of money received.** A pledge's paid amount is the sum of its gifts. Progress, donor lists, thank-yous and tax receipts all read gifts.

## Money flow

- `PledgeService::createPledge()` creates the pledge and, for a member, one open invoice per installment (`invoiceable` = the pledge, line `pledge_id` set, GL account from the campaign). Uneven cents go on the first installment.
- `Invoice::applyPayment(Payment)` spreads a payment across invoice lines in sort order and updates the invoice's paid amount and status. For each pledge line it reaches, it calls `PledgeService::recordInvoiceItemPayment()`, which records a gift. Both the admin "mark as paid" screen and member online payments use it, so a pledge paid either way records its gifts.
- `PledgeService::recordOfficeGift()` handles office entry. Against a member's pledge it creates payments on the pledge's open invoices, oldest first, and calls `applyPayment`. Anything left over, or a gift with no invoices, becomes a gift directly.
- Saving or deleting a gift refreshes its pledge's status (`fulfilled` when paid in full).
- `PledgeService::cancelPledge()` cancels the pledge and its unpaid invoices. Gifts already received stay.

## Reports

`CampaignReportService` computes everything from pledges and gifts: the summary (committed = pledged + gifts with no pledge), donor rows, the gift level each donor's commitment reaches, members not yet given (current, living members), lapsed donors (gave to the comparison campaign but not this one), the year-over-year comparison with retention, and pledge aging. Aging walks each pledge's installment plan, with payments covering the earliest installments first, so it works for non-member pledges that have no invoices.

## Letters and email

`FundraisingLetterService` renders three editable PDF templates (slugs `fundraising-thank-you`, `fundraising-pledge-reminder`, `fundraising-tax-receipt`). Each falls back to the HTML in `resources/views/fundraising/templates/`. Field values are escaped; only the tax receipt's `{{gift_table}}` is raw HTML.

`FundraisingOutreachService` sends thank-yous (and stamps `thanked_at`), reminders, tax receipts and appeals through `EmailSetting::configureMailer()`. If no sender address is set, it throws `EmailNotConfiguredException`, which the controllers show as an error message. Appeal bodies are plain text: the text is escaped, then personalized with `{{first_name}}`, `{{full_name}}`, `{{campaign_name}}`, `{{organization_name}}`, `{{give_url}}` and `{{pledge_balance}}`.

### Unsubscribing from appeals

Opt-outs live in `fundraising_unsubscribes` (`FundraisingUnsubscribe`), keyed by lower-cased email, and cover appeals from every campaign. `FundraisingOutreachService::audience()` leaves those addresses out; the appeal preview returns how many as `unsubscribed`. Thank-yous, reminders and tax receipts are still sent.

Each appeal gets an unsubscribe link in its footer and `List-Unsubscribe` plus `List-Unsubscribe-Post: List-Unsubscribe=One-Click` headers (RFC 8058). The link's token is the address encrypted with the app key, in URL-safe base64, so it can't be guessed or altered; rotating `APP_KEY` invalidates links already sent. `GET /fundraising/unsubscribe/{token}` asks for confirmation, so link scanners don't unsubscribe anyone. `POST` to the same address unsubscribes: a form on that page, or a mail app's one-click request, which gets an empty 200. `POST .../resubscribe` undoes it. These routes are exempt from CSRF in `bootstrap/app.php` and throttled.

## Public giving

- `/give/{slug}`: the page, shown when the campaign is public and not a draft. It accepts gifts while the campaign is active and within its dates.
- `POST /give/{slug}`: throttled at 10 a minute, with a honeypot field. Cards go through Stripe (a payment method from Stripe.js) or Authorize.Net (card fields). PayPal is not offered for public gifts. A logged-in member's gift is recorded to the member; otherwise to a `Donor`, matched by email. The thank-you email goes out at once.
- `/give/{slug}/widget`: a small thermometer page to embed with an iframe.

## Permissions and routes

- Admin screens are under `/admin/fundraising`, gated by the `fundraising` permission (`Permission::Fundraising`), which the Synagogue Admin role has.
- Members use `/member/pledges` to see their pledges and gifts and to pledge to open campaigns.

## Tests

`tests/Feature/FundraisingTest.php`
