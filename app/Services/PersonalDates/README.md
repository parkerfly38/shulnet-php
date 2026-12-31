# Personal dates (`App\Services\PersonalDates`)

Birthdays, anniversaries and yahrzeits that members add for themselves (issue #104).

| Class | Does |
|---|---|
| `MemberDates` | One member's dates: add, change, and `between()` for their calendar and private feed |
| `Occurrences` | Which civil dates a yearly date falls on |
| `PersonalDateRules` | What counts as a valid Hebrew or civil date |
| `YahrzeitReview` | The office's side: what is waiting, possible duplicates, accept, decline |

Screens: `Member\PersonalDateController` (`/member/my-dates`) and `YahrzeitReviewController` (`/admin/yahrzeits/review`,
Yahrzeits permission).

## Rules

- Birthdays and anniversaries of family and friends are in `personal_events`. The member's own are `members.dob` and
  `members.anniversary_date`, which the gabbai dashboard uses; nothing here reads or changes those. Only the member sees them. The office doesn't, so they are not
  in the audit log either.
- Yahrzeits are in the `yahrzeit` table with a `review_status`:
  - `official`: the default, and the only kind any other code sees. A global scope on `Yahrzeit` hides the rest from
    lists, reports, reminders, letters, search and the AI assistant. Code that queries the table without the model
    must check the column itself.
  - `pending`: added or changed by the member, waiting for the office.
  - `declined`: not in the official list. It stays on the member's own calendar.
- An unofficial yahrzeit has exactly one member. It is deleted with them.
- The office can link the member to a yahrzeit already in the list instead of accepting a duplicate.
- Members can change or delete unofficial yahrzeits. Changing one sends it back to `pending`. For official ones they
  ask the office.
- The member's feed and calendar show all of their yahrzeits, so accepting one doesn't make it disappear.
- Yahrzeits always go by the Hebrew date, with the Adar rules of `HebrewCalendarService::getNextYahrzeitDate()`.
- Birthdays and anniversaries go by the calendar they were entered in. Hebrew ones in Adar fall in Adar II in a leap
  year, which differs from the yahrzeit rule. February 29 falls on February 28 in other years.
