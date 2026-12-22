# Statements (`App\Services\Statements`)

Account statements and year-end tax statements (issue #90). Nothing is stored but the send log: every statement is
worked out from invoices, payments and gifts when it is printed or sent.

| Class | Does |
|---|---|
| `PaymentRecords` | Which payments count and the local day each was received. Both statements read payments through it |
| `AccountStatements` | `forMembers($members, $from, $to)`: opening, lines, closing, aging |
| `TaxStatements` | `forYear($year, $keys)`: contributions, benefit value and other payments per person (`m12` member, `d4` donor) |
| `StatementLetters` | Figures to HTML through the editable templates `account-statement` and `tax-statement`, and HTML to PDF |
| `StatementMailer` | Queue in `statement_sends`, send, log |

Screens: `StatementController` (`/admin/statements`, Finance permission) and `Member\StatementController`.

## Account statement rules

- Draft invoices don't count. A cancelled invoice is not a charge, but money paid on it is still a payment.
- A refund is a negative payment on its own date. A payment the bank took back disappears, with any refund of it.
- If an invoice's `amount_paid` differs from its payment records (typed on the invoice form), a line makes up the
  difference. So the closing balance today always equals the sum of the invoices' balances.
- Aging less credit is the closing balance.

## Tax statement rules

- Campaign gifts count, less `benefit_value`. Pledge invoice lines are left out because their gifts are already there.
- An invoice line counts when its GL account has `tax_deductible`. Dues with no GL account follow the
  `membership_dues_tax_deductible` setting. Seats and tuition never count.
- Which lines a payment paid isn't stored. It is replayed: payments fill lines from the top, as in
  `Invoice::applyPayment()`. The first dollars of a line pay its `benefit_value`.
- Refunds come off the payment they refund, in the year of that payment, the same as `RefundLedger` does for gifts.
- Every dollar of a payment is a gift, a contribution or an "other payment". Amounts typed on an invoice with no
  payment record have no date and are left out.

## Sending

`queue()` writes a row per person, `sendQueued()` claims each row before sending it. The request sends the first 10 and
`statements:send` (every minute) the rest. A row stuck on `sending` was cut off; it becomes `failed` after 15 minutes and
is never sent again automatically, since it may have arrived.
