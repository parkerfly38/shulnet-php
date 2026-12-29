# Refunds (`App\Services\Payments\Refunds`)

Staff with the Finance permission refund a payment from the invoice page (issue #89). A refund is a `Payment` with a
negative amount and `refund_of_id` set. The original payment stays `completed`, so closed months keep their totals.

| Class | Does |
|---|---|
| `Refunds` | The whole flow: reserve, call the processor, record, audit. Entry points: `refund()`, `answer()`, `failedAtProcessor()` |
| `RefundLedger` | Invoice lines, invoice status and campaign gifts. Knows nothing about processors |

## States of a refund

- **`processing`**: written before the processor is called. It counts as refunded and blocks other refunds of that payment.
- **`completed`**: the money went back and the books are updated.
- **`failed`**: no money moved.

An unclear answer (timeout, 5xx, held for review) or a crash leaves it `processing`. Staff look it up in the processor
and answer yes or no on the invoice page. It is never sent again automatically.

Double submits are stopped by `refund_key` (one per form shown, unique) and by a lock on the original payment.

## The books

- An overpayment is refunded first and reopens nothing. Then the lines the payment paid reopen, last line first.
- Gifts the payment made shrink, or are deleted at zero. They keep their original date, so the tax receipt for the year
  of the gift changes. No negative gift is added in the year of the refund.
- A cancelled invoice stays cancelled. Autopay is stopped for an invoice a refund reopens.

## Processors

`PaymentGatewayInterface::refundPayment()` defines the result. The gateway is the one that took the payment, even if
Settings has since changed.

- **Stripe**: idempotency key. `refund.failed` webhooks put the money back on the invoice and email the office.
- **PayPal**: needs the capture ID, not the order ID. The SDK returns errors as responses, so check `isError()`.
- **Authorize.Net**: refunds settled payments only. An unsettled one can be voided in full but not in part.
