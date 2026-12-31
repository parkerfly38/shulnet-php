# GL batches (`App\Services\GLBatches`)

Hands money movements to accounting software in recorded batches (issue #99). The issue asked for a QuickBooks Online
API connection; batches imported by file were chosen instead, so there are no tokens and no OAuth.

| Class | Does |
|---|---|
| `GLBatches` | The whole flow: `preview()`, `create()`, `markPosted()`, `void()` |
| `UnpostedEntries` | Finds money that is in no batch yet, and corrections for posted money that was taken back |
| `EntryLines` | Splits one amount into balanced lines, in cents |
| `BatchAccounts` | The office's choice of accounts: deposits by payment method, and income with no account |
| `Journal` | Adds entries up by day and account, and writes the QuickBooks file |

Screens: `GLBatchController` (`/admin/gl-batch`, Finance permission). `App\Exports\GLBatchExport` is the detailed Excel file.

## Rules

- **Once only.** Every entry has a `source` ("payment:12", "gift:3", "invoice:5") that is unique in the database, so two
  people making batches at once can't both take a payment. Voiding a batch deletes its entries, which releases them.
- **Balanced.** The deposit account is debited and income credited. Refunds are the reverse.
- **Nothing dropped silently.** Income with no GL account stops the batch, unless the office chose an account for it.
- **What counts** matches `PaymentRecords`: completed payments, by the synagogue's calendar day. It adds gifts that came
  without an invoice, and amounts typed on an invoice with no payment record, dated by the invoice.
- **Shares.** A payment is spread over the invoice's lines in proportion to their totals, not in the order
  `Invoice::applyPayment()` pays them. Tax goes to the account for income without one.
- **Fixed once made.** Entries keep copies of names and amounts. Only the name in QuickBooks is read at download.
- **Corrections.** If posted money is later returned by the bank or its record deleted, the next batch gets the opposite
  entry ("undo:payment:12"). A return is dated the day it happened, or the first day of the batch if that is earlier. A
  deletion is dated the last day of the batch, since nobody knows when it happened.

## Limits

- Not followed after posting: an amount typed on an invoice that is changed later, or a changed account on a line.
- Money entered in the books before the first batch isn't known here, so a later bank return of it isn't corrected.
- Processor fees aren't recorded in ShulNET. Use a clearing account for the processor and enter fees in QuickBooks.

## The QuickBooks file

From Intuit's help pages (December 2026), not tried in a real QuickBooks company:

- Columns are Journal No., Journal Date, Account Name, Description, Debits, Credits. The import screen maps them.
- Sub-accounts are "Parent:Sub". Accounts must already exist. Account numbers should be off during the import.
- Fewer than 1,000 rows. Intuit says this about imports in general, not journals in particular.
- One journal per day, numbered "GL-00001-1". Intuit's duplicate number warning is a second guard against double entry.
