# Sign-up sheets

A sign-up sheet is a form (`forms.is_sign_up`) with dated slots that members take: meal trains, kiddush sponsorships,
learning. It shares the form builder, questions and submissions with other forms. What only sheets have is here.

| File | What it does |
|------|--------------|
| `SheetEditor` | Saves a sheet with its slots, and the rules for its fields |
| `SlotClaims` | Takes and frees slots, with their invoice |
| `CareAlerts` | The link to a member care alert, and who may see it |
| `Reminders` | Which slots are due a reminder email, and sending them (`signups:send-reminders`) |
| `AnswerRules` | Validation for a form's questions, also used by public forms |

Tables: `form_slots`, and `form_slot_claims` with one row per taken slot.

## Rules

- **One person per slot.** `form_slot_claims.form_slot_id` is unique, so two people can't get the same slot even at the
  same moment. For three helpers on one day, add three slots.
- Taking several slots is all or none.
- A form is a sheet or not from the start, and doesn't change. Sheets refuse public submissions.
- **Paid slots** make one invoice, with a line per slot posted to the sheet's GL account. A sheet with a price must have
  an account. The invoice is due on the first paid slot's date, or in 30 days if that is today. The slot is held whether
  or not the invoice is paid.
- **Cancelling:** members can cancel until the day has passed, unless money has been paid or is on its way. The unpaid
  line comes off, and an invoice left empty is cancelled. The office can free any slot. A paid charge, or one whose line
  was replaced by hand, stays on the invoice for the office to refund or adjust.
- A taken slot can't be edited or removed, and a sheet with taken slots can't be deleted.
- **Care alerts are confidential.** Staff see and choose only alerts for notes they may see. Members see the sheet's name
  and description, never the alert, and see that a slot is taken, never by whom.
- **Reminders** are one email per member and sheet, the sheet's number of days before. A missed day catches up. Someone
  who signed up inside that window isn't reminded. Closing a sheet doesn't stop them.
- "Today" is in the `site_timezone` setting's time.

Tests: `tests/Feature/SignUpSheetsTest.php`.
