# Paying an invoice with PayPal (`App\Services\Payments\PayPal`)

`PayPalCheckout` is the whole flow; `App\Services\PayPalPaymentGateway` only talks to PayPal. The browser part is
`resources/js/components/payments/paypal.tsx`.

1. **Order.** The page posts an amount to `member.invoices.payment.paypal-order`. The server checks it against the
   balance and creates the order, with the invoice in `custom_id`.
2. **Approve.** The member approves the order in PayPal's window. Nothing is charged yet.
3. **Capture.** The page posts `order_id` and `amount` to `member.invoices.payment.store`. The server reads the order,
   checks its invoice, currency and amount, captures it, checks the capture too, and records the payment.

Rules:

- `payments.paypal_order_id` is unique, so an order pays once. Sending it again returns the first payment.
- `transaction_id` is the capture ID, because refunds need it.
- PayPal's `invoice_id` field is not used: PayPal refuses a repeated one, which would block a second partial payment.
- An unclear capture is tried once more (PayPal captures an order only once). If it is still unclear, or the money was
  taken but doesn't match or can't be recorded, the Finance staff are emailed the order ID and the member is told to
  contact the office. It is never reported as "not charged".
- Orders ask for immediate payment, so bank-funded eChecks are refused. A capture PayPal holds for review is recorded
  as `pending`, like a bank payment, and `payments:reconcile-bank` settles or fails it.
