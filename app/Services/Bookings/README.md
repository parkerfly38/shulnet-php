# Bookings

Members ask for rooms and items, such as a Torah scroll, and the office approves (issue #100).

| File | What it does |
|------|--------------|
| `Bookings` | Every change to a booking: request, book directly, approve, decline, cancel. Finds conflicts |
| `Availability` | A resource's hours and limits, and what time it is at the synagogue. Doesn't look at other bookings |
| `BookingCharge` | The invoice for a fee, and taking it off again |
| `DecisionNotice` | The email to the member about the office's answer |
| `MonthGrid` | The days a month calendar shows |

Tables: `bookable_resources` and `bookings`.

Screens: `BookingController` and `BookableResourceController` (`/admin/bookings`, Events permission), and
`Member\BookingController` (`/member/bookings`).

## Rules

- **Only approved bookings hold a time.** Several members can ask for the same time and the office chooses. Whatever
  approves a booking must lock its resource's row first and then check for conflicts, as `Bookings` does. That is what
  prevents double-booking, since the database has no rule for overlapping times.
- One booking may start the moment another ends, unless the resource keeps minutes free between them. That gap applies to
  the office too. Hours, notice and the other limits apply only to members.
- **Overnight** bookings, where allowed, only have to start and end in open hours: picking up and returning.
- **The internal calendar** is `/admin/bookings`, read straight from `bookings`. Bookings aren't copied into `event`, so
  the two can't disagree. Events don't block a room; the office books it for them.
- **Privacy:** members see when something is booked, never by whom or what for.
- **Fees** are set for each resource, copied to the booking when it is requested, and can be changed on approval, which
  makes the invoice. It is due the day of the booking, or in 30 days if that is today or past.
- **Cancelling:** members can cancel until it starts, unless money has been paid or is on its way. The unpaid line comes
  off, and an invoice left empty is cancelled. The office can always cancel; a paid charge, or one whose line was replaced
  by hand, stays on the invoice to refund or adjust.
- Times are wall-clock times in the `site_timezone` setting's zone, like event times.
- Current adult members can ask, as in the member directory. A resource with bookings can't be deleted, only closed.

Tests: `tests/Feature/BookingsTest.php`.
