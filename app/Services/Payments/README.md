# Bank account payments (`App\Services\Payments`)

ACH / bank account payments (issue #87) for Stripe (ACH Direct Debit, `us_bank_account`) and Authorize.Net
(eCheck). `CardPayments` charges a newly entered card for an invoice, for both the member pay page and the mobile API,
through `App\Services\PaymentService` and its gateways. The server always makes the charge; never record a payment because
the caller says it happened. PayPal has its own folder and
README, `PayPal/`; the reconcile command also settles PayPal payments held for review.

## Lifecycle

1. **Accepted.** The member pay page (`Member\PaymentController`) or the giving page (`GiveController`) gets a
   processor result. For Stripe, the browser asks `.../bank-intent` for a PaymentIntent, links the bank with
   Stripe.js and confirms it; the server then checks the intent with `StripeAch::confirmedIntent` (amount,
   currency and metadata must match). For Authorize.Net, `AuthorizeNetEcheck::charge` debits the account
   directly; the account number is never stored.
2. **Pending.** `BankPayments` records an invoice `Payment` (`payment_method = ach`, `status = pending`) or a
   `Gift` with `settlement_status = pending`. Pending money doesn't count: the invoice is not paid down
   (`Invoice::displayStatus()` shows "pending", and `payableBalance()` stops a second payment), and the `Gift`
   global scope `settled` hides the gift from every total, list and receipt.
3. **Settled or failed.** `BankSettlement::apply()` takes a processor report and:
   - settled: completes the payment and calls `Invoice::applyPayment()`, or clears the gift and sends the receipt;
   - failed before settling: marks it failed (it never counted);
   - returned after settling: `Invoice::reversePayment()` takes it back off the invoice, which reopens it.
   Failures and returns email every user with the Finance permission (`BankPaymentFailedMail`).

Every step is idempotent, so the webhook and the poller can both report the same transaction.

## Who reports settlement

- **Stripe:** `POST /webhooks/stripe` (`StripeWebhookController`, signed with the `stripe_webhook_secret`
  setting). It handles `payment_intent.succeeded`, `payment_intent.payment_failed`, `payment_intent.canceled`
  and `charge.dispute.created` (a return after settling).
- **Authorize.Net:** no settlement webhook, so `payments:reconcile-bank` (hourly) polls pending eChecks, and
  settled ones for 14 days to catch returns. It also polls pending Stripe intents in case a webhook was missed.

## Settings

`ach_enabled` turns the bank option on (only with Stripe or Authorize.Net, configured). Turn on ACH Direct Debit
or eCheck in the processor account first.
