# Autopay (`App\Services\Autopay`)

Charges a member's default saved payment method for each invoice on its due date (issue #88). Built on
`App\Services\Payments\Vault`.

| Class | Does |
|---|---|
| `Autopay` | Turning it on and off, and which invoices it covers |
| `AutopayRunner` | One run of `autopay:charge` (daily; `--dry-run` lists without charging) |
| `RetryPolicy` | The `autopay_retry_days` setting: "3,7" is a retry after 3 days, another 7 days later, then give up |
| `AutopayMailer` | Receipt and final-failure emails to the member |

## Rules

- Covers `open`, `partial` and `overdue` invoices due on or after the day the member turned autopay on. Never drafts.
  `MembershipBillingService` therefore issues dues as `open`, not `draft`, for members on autopay.
- "Today" is the date in the `site_timezone` setting.
- `autopay_enrollments` rows are ended, not deleted, so the member's authorization stays on record.
- The default method can't be removed while autopay is on.

## One charge (`autopay_charges`, one row per invoice)

`processing` → `paid`, or `clearing` (bank debit) → `paid`, or `retrying` → … → `failed`.

- The row is saved as `processing` before the processor is called. If the answer is unclear, or the run dies, the
  row becomes `failed` and the office is asked to check. It is never charged again automatically.
- Bank debits are followed up on later runs, by reading the `Payment` that `BankSettlement` updated. A failed debit is
  retried at most twice (Nacha rule). One returned after clearing is flagged, not retried.
- `failed` emails the member and everyone with the Finance permission, and flags the invoice in the office screens.
- A processor outage stops the run without using up an attempt.
