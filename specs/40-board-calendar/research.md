# Research: Board Calendar Visibility

## 1. How a calendar names its audience

**Decision**: Keep the existing `public` and `members_only` flags. Add a nullable
`board_id` on `calendars`. A calendar has one audience:

- `board_id` set → board calendar
- else `members_only` → members only
- else `public` → public
- else → administrators only

Saving a board audience clears `public` and `members_only`. Saving public or
members-only clears `board_id`.

**Rationale**: The 1.0.9.7 calendar already uses those two flags, and
`members_only` already wins over `public`. A single foreign key matches the spec
rule that a calendar has one board. Existing calendars keep their current
audience with `board_id` null.

**Alternatives considered**:

- A new `audience` enum replacing the flags. Cleaner long-term, but it rewrites
  every public-calendar query on this release branch.
- A `board_calendar` pivot for many boards. The spec says one board.

## 2. Who counts as a board member

**Decision**: A current term on `board_member`: `term_end_date` is null or on/after
today. Reuse `Member::activeBoards()` and `Board::activeMembers()`.

**Rationale**: The spec defines board members as current Board-record terms, not
the `board_officer` staff role. `Member::boards()` still returns expired terms;
calendar access must not use that relation.

**Alternatives considered**:

- Grant access to every `board_officer`. That role can open leadership screens
  and is not the same as sitting on a named board.
- Match the member board page, which currently admits any `board_member` row,
  including an ended term. Calendar access follows the spec, not that looser
  page check.

## 3. Where a board member sees the calendar

**Decision**:

- Signed-in current board members see board calendars and their events on
  `/calendar`, the existing member-facing calendar.
- The member board page lists calendars assigned to that board and links into
  `/calendar?calendar={slug}`.
- The member iCal feed includes those board events for that member only.
- Staff with the events permission still see every calendar in admin.

**Rationale**: `/calendar` already distinguishes visitors from signed-in members.
The board page is where board members already go. Growing
`MemberDashboardController` would add calendar rules to a known hub.

**Alternatives considered**:

- A new `/member/calendars` area. Extra navigation for a view-only list.
- Showing board events on My Events. That page is RSVP and registration, and it
  lives on `MemberDashboardController`.

## 4. Event visibility on a board calendar

**Decision**: An event on a board calendar is visible to a current member of that
board when the event is listed (`public` true) or when staff are viewing admin.
It is never publicly visible and never members-only-visible. Board events are
view-only for board members. Guest registration stays closed.

**Rationale**: Event rows already have their own `public` and `members_only`
flags. Board audience is decided by the calendar, then the event's listed flag.

**Alternatives considered**:

- Ignore event flags and show every event on a board calendar. That would expose
  unlisted staff drafts.

## 5. Board deletion and audience changes

**Decision**: `calendars.board_id` uses `nullOnDelete`. When the board is gone,
the calendar becomes administrators-only. Staff see a notice on the calendar
page if they open it after the board was removed. Audience changes are recorded
by adding the `Auditable` trait to `Calendar`.

**Rationale**: The spec says a deleted board returns the calendar to
administrators only. `Calendar` is not audited today; FR-010 requires a record
of who changed the audience.

**Alternatives considered**:

- Restrict delete while calendars point at the board. Safer for data, but the
  spec asks for administrators-only fallback.
- Log only `board_id` through a custom observer. The existing audit trait
  already records field changes.

## 6. Tests

**Decision**: Add `tests/Feature/BoardCalendarTest.php` covering assignment,
current-term access, non-member denial, visitor denial, ended-term denial,
public-calendar exclusion, member-feed inclusion, and unchanged public /
members-only behavior. Extend `PublicCalendarTest` only where a shared helper
must learn about board calendars.

**Rationale**: The constitution requires a test that fails if the visibility
rule breaks. The spec's independent tests are feature tests.

**Alternatives considered**: Unit-only tests of a visibility helper. Those miss
the HTTP surfaces board members actually use.
