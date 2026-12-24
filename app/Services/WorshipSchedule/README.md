# Service schedule (`App\Services\WorshipSchedule`)

Service times worked out from rules, put on a calendar, and emailed to members every week (issue #94).

| Class | Does |
|---|---|
| `SchedulePolicy` | The settings: calendar, first day of the week, when the email goes out. Which week is due |
| `DayTypes` | What kinds of day a date is: weekday, Shabbat, eve, Yom Tov, fast... |
| `ServiceRule` | One rule (days, and a fixed time or an offset from a zman), and which rule a day follows |
| `RuleClock` | The time a rule gives on a date |
| `ScheduleGenerator` | `run()` brings the calendar's events in line with the rules, from today to 91 days ahead |
| `WeeklySchedule` | `from($date)` is seven days of times, holidays, parsha and candles, for every screen. A lobby display (#105) can use it as it is |
| `ScheduleMailer` | Who gets the email, and sending it once to each address |

`App\Models\WorshipService` is a service with its rules. Its dates are ordinary `event` rows (`worship_service_id`,
`service_date`), so they show on the public calendar, in iCal feeds and in the member portal.

Commands: `services:generate` (daily) and `services:email-schedule` (hourly; `--dry-run` shows the next email).
Screen: `ServiceScheduleController` (`/admin/service-schedule`, Events permission).

## Rules

- A service has at most one event a day (a unique index). An early and a late Shacharit are two services.
- When a day fits several rules, the most particular type wins, in the order of `DayTypes::ALL`; then a rule limited to
  certain weekdays; then the first listed.
- Shabbat and Yom Tov are never also a weekday, fast or Rosh Chodesh. Yom Tov on Shabbat uses the Yom Tov rule, or else
  the Shabbat one. Ta'anit Bechorot is not a fast day here. Chanukah starts on the 25th of Kislev.
- Offsets count from the zman as ShulNET displays it, to the minute, then round to the clock. So a time can always be
  checked against the zmanim members see.
- Candle lighting gives a time only on days when candles are lit. Havdalah always gives one.
- "Today" is the date in the `site_timezone` setting. Past dates are never changed.

## Changes made by hand

- Editing a service's event anywhere (page or API) sets `is_exception`, and the generator leaves it alone. Deleting one
  adds its date to `skipped_dates`. Both hang on the `Event` model; `Event::query()->update()` would bypass them.
- They belong to the service and date, not to a rule, so they survive any change to the rules.
- "Use the rules" and "Restore" on the page undo them.
- A date the rules no longer give is removed, unless someone is registered for it.

## Weekly email

- Off until the office turns it on. It covers the first schedule week to start on the day it is sent or later.
- `schedule_emails` has one row per week and address, written before sending. A `failed` row is tried again on later runs
  the same day; one left `sending` by a crash is not, since it may have arrived.
- Skipped when more than 24 hours late, when the week has nothing in it, or when due before the settings were last saved.
- Goes to people of type "member" who aren't deceased, except addresses in `schedule_unsubscribes`.
