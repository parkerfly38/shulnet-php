# Yahrzeit reminders (`App\Services\YahrzeitReminders`)

Reminds mourners by email, push notification and text before a yahrzeit (issue #92).

| Class | Does |
|---|---|
| `ReminderPolicy` | The settings: on/off, days before (`10` or `10,3`), channels |
| `ReminderSchedule` | `between()` lists the reminders still to go out on a range of days. Used by the run and the preview |
| `PlannedReminder` | One reminder: mourner, yahrzeit, dates, where it goes |
| `ReminderRunner` | `run()` sends today's |

Command: `yahrzeits:send-reminders` (daily; `--dry-run` lists without sending, and `--date=` previews another day).
Screen: `YahrzeitReminderController` (`/admin/yahrzeit-reminders`, Yahrzeits permission).
The email is `YahrzeitReminderMail`, the same letter the office sends by hand.

## Rules

- Off until the office turns it on.
- `yahrzeit_reminders` has one row per mourner, yahrzeit, Hebrew year and step, written before anything is sent. A
  `failed` row is tried again on later runs; one left `sending` by a crash is not, since it may have arrived.
- Email, push and text are one reminder. It counts as sent once any gets through. A text counts once it is queued.
- Texts go through `App\Services\Sms`, which decides who may be texted.
- Only the latest step reached is sent, at most 3 days late, and never on the yahrzeit itself.
- Dates come from `HebrewCalendarService::getNextYahrzeitDate()`, including its Adar rules: Adar and Adar I are observed
  in Adar I in a leap year, Adar II in Adar II, and all of them in Adar in a regular year.
- The stored Hebrew date is used as it is. There is no setting for a death after sunset.
- Deceased members get no reminders. Yahrzeits with no usable Hebrew date are counted on the screen.
- Reminders sent by hand are not logged here, so they don't stop an automatic one.
- "Today" is the date in the `site_timezone` setting.
