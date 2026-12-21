# Saved payment methods (`App\Services\Payments\Vault`)

Members' cards and bank accounts, kept by Stripe or Authorize.Net (issue #88). PayPal is not supported.
The `saved_payment_methods` table holds the processor's customer and method tokens, a label, the last four
digits and the card's expiry. Never store a card, account or routing number.

| Class | Does |
|---|---|
| `SavedMethods` | List, default, add, remove. Shows only the active processor's methods, and banks only while `ach_enabled` is on |
| `StripeVault` | SetupIntents confirmed in the browser by Stripe.js; the server reads the result back and checks it is the member's |
| `AuthorizeNetVault` | Customer payment profiles (CIM); the number passes through the server once |
| `InvoiceCharger` | Charges a method for an invoice and records the `Payment`. Used by the pay page and by autopay |

## Charge outcomes

`PaymentVault::charge()` has four outcomes, and callers must keep them apart:

1. **Returns.** `settled` is false for a bank debit. It is recorded as pending and settles like any other (see `../README.md`).
2. **`PaymentDeclinedException`.** Nothing was charged. Safe to try again.
3. **`GatewayUnavailableException`.** Nothing was charged, and it isn't the member's fault (bad API key, rate limit).
4. **Any other exception.** Unknown: the money may have been taken. Never charge again automatically.

Stripe banks use instant verification only, because an account waiting on micro-deposits can't be charged.
