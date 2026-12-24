# Implementation Plan: Board Calendar Visibility

**Branch**: `fix/40-board-calendar` | **Date**: 2026-12-24 | **Spec**: [spec.md](./spec.md)

**Input**: Feature specification from `/specs/40-board-calendar/spec.md`

## Summary

Staff who manage calendars can assign a calendar to one board. Current members
of that board can see the calendar and its listed events after signing in.
Visitors, other members, and former board members cannot. Public, members-only,
and administrators-only calendars keep their current audiences. Help pages and
the calendar form describe those real choices.

Technical approach: add nullable `calendars.board_id`, keep the existing
visibility flags, and put the combined audience rule in a calendar visibility
service used by admin forms, `/calendar`, the member board page, and the member
iCal feed. See [research.md](./research.md).

## Technical Context

**Language/Version**: PHP 8.4+, TypeScript, React 19

**Primary Dependencies**: Laravel 13, Inertia, existing Calendar / Board / Event models

**Storage**: Existing congregation database. New nullable `calendars.board_id`.
SQLite in tests; MySQL, MariaDB, and Postgres in deployment.

**Testing**: PHPUnit feature tests (`php artisan test`), plus browser checks of
the calendar form and member board page

**Target Platform**: ShulNET web app on the 1.0.9.7 release branch

**Project Type**: Laravel + Inertia web application

**Performance Goals**: Calendar list and month view stay a single request; board
membership is resolved from the signed-in member's current boards

**Constraints**: One audience per calendar. Board members get view access only.
Do not grow `MemberDashboardController`, `app-sidebar.tsx`, or shared type hubs
unless a board-page type must live next to that page. Keep SQLite/MySQL/Postgres
behavior aligned.

**Scale/Scope**: One congregation. A handful of boards and calendars. Four user
stories from the spec.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Notes |
|---|---|---|
| I. Congregation outcome | Pass | Board members can see a board calendar. Docs-only close is out of scope. |
| II. Truthful surface | Pass | US4 updates help text and the form together with the new audience. |
| III. TOCA | Pass | Visibility rule lives in a calendar service. Member board page and `/calendar` stay the surfaces. `MemberDashboardController` is not the home for this rule. |
| IV. Access and privacy | Pass | Current board term required. Board members do not receive events permission. Visitors stay out. |
| V. Dates and visibility | Pass | Existing public and members-only rules stay. Board calendars never become public by accident. |
| VI. Tests | Pass | Feature tests cover assignment and each denial path. Browser check of the form and board page. |

Post-design re-check: still pass. `board_id` plus the existing flags is the
smallest change that preserves current audiences.

## Project Structure

### Documentation (this feature)

```text
specs/40-board-calendar/
├── spec.md
├── plan.md
├── research.md
├── data-model.md
├── quickstart.md
├── contracts/
│   ├── calendar-audience.md
│   └── member-board-calendar.md
├── checklists/
│   └── requirements.md
└── tasks.md
```

### Source Code (repository root)

```text
app/
├── Models/Calendar.php
├── Models/Board.php
├── Models/Event.php
├── Models/Member.php
├── Services/Calendar/CalendarVisibility.php
├── Http/Controllers/CalendarController.php
├── Http/Controllers/PublicCalendarController.php
├── Http/Controllers/CalendarFeedController.php
└── Http/Controllers/Member/BoardController.php

database/migrations/
└── *_add_board_id_to_calendars_table.php

resources/js/pages/
├── calendars/create.tsx
├── calendars/edit.tsx
├── calendars/show.tsx
├── calendars/index.tsx
└── member/boards/show.tsx

public/user-docs/calendars.html

tests/Feature/
├── BoardCalendarTest.php
└── PublicCalendarTest.php
```

**Structure Decision**: Stay inside the existing Laravel + Inertia layout. New
code is the migration, `CalendarVisibility`, and the board-calendar feature
test. Other files gain the board audience without taking on unrelated domains.

## Complexity Tracking

No constitution violations.
