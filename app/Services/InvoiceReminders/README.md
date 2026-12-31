# Invoice reminders (`App\Services\InvoiceReminders`)

Emails members about unpaid invoices before and after the due date, and can text them too (issue #91).

| Class | Does |
|---|---|
| `ReminderPolicy` | The settings: on/off, days from the due date (`-7,0,30,60,90`), kinds turned off, subject |
| `InvoiceKind` | What an invoice is for: dues, pledge, tuition, seating, event, cemetery, other |
| `ReminderRunner` | `due()` lists what a day's run would send; `run()` sends it |
| `ReminderLetter` | Subject and body, from the editable `invoice-reminder` PDF template |

Command: `invoices:send-reminders` (daily; `--dry-run` lists without sending, and `--date=` previews another day).
Screens: `InvoiceReminderController` (`/admin/invoice-reminders`, Finance), and Reminders on the admin invoice page.

## Rules

- Off until the office turns it on.
- `invoice_reminders` has one row per invoice and step, written before the email goes out. A `failed` row is tried again
  on later runs; one left `sending` by a crash is not, since it may have arrived.
- Email and text are one reminder. It counts as sent once either gets through. A text counts once it is queued, and
  goes only to members who agreed (`App\Services\Sms`).
- Changing the due date doesn't repeat a step that already went out.
- Only the latest step reached is sent, at most 3 days late. So turning reminders on doesn't email everyone with an old
  balance, and missed runs don't pile up.
- A step dated on or before the day the invoice was created is skipped. So is a "before" step once the due date passes.
- Skipped: draft, paid and cancelled invoices, balances covered by a bank payment that is clearing, members marked "No
  invoice reminders" or deceased, and invoices autopay will still charge. Once autopay gives up, reminders resume.
- "Today" is the date in the `site_timezone` setting.
