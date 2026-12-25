# Quickstart: Board Calendar Visibility

## Prerequisites

- App running from this branch
- An admin user with the events permission
- Two member logins linked to member records
- One board, with the first member on a current term

## Setup

1. Sign in as admin.
2. Open `/admin/calendars/create`.
3. Create calendar `Board Planning`, choose the board audience, pick the board,
   and save.
4. Create a listed event on that calendar.

## Checks

1. Sign in as the current board member. Open `/member/boards/{id}` and follow
   the board calendar link. The event is visible.
2. Open `/calendar`. The board calendar and event are listed.
3. Sign in as the member who is not on the board. `/calendar` does not show the
   board calendar. `/calendar?calendar={slug}` is not found.
4. Sign out. `/calendar` does not show the board calendar.
5. End the first member's board term. Sign in again. The board calendar is gone.
6. Confirm a public calendar and a members-only calendar still behave as before.
7. Open `public/user-docs/calendars.html`. The audiences listed match the form.

## Automated tests

```bash
php artisan test --filter=BoardCalendarTest
php artisan test --filter=PublicCalendarTest
```

Expected: board-calendar cases pass, and existing public-calendar cases still
pass.
