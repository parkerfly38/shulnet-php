# Tasks: Board Calendar Visibility

**Input**: Design documents from `/specs/40-board-calendar/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/, quickstart.md

**Tests**: Included. The constitution and the spec's independent tests require a
failing feature test before the visibility rule is treated as done.

**Organization**: Tasks are grouped by phase, then by user story. IDs are numbered
in execution order.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: Which user story this task belongs to (US1, US2, US3, US4)
- Include exact file paths in descriptions

## Phase 1: Setup

**Purpose**: Confirm the branch and the feature docs before code changes

- [X] T001 Confirm the working branch is `fix/40-board-calendar` and that it was cut from `origin/1.0.9.7`
- [X] T002 Read `specs/40-board-calendar/spec.md`, `plan.md`, `data-model.md`, and both files in `specs/40-board-calendar/contracts/`
- [X] T003 [P] Create `tests/Feature/BoardCalendarTest.php` with the feature-test class and `RefreshDatabase`

---

## Phase 2: Foundational

**Purpose**: Shared audience storage and visibility rule. Blocks every user story.

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

- [X] T004 Add migration `database/migrations/2026_12_24_000001_add_board_id_to_calendars_table.php` for nullable `Calendar.board_id` in `specs/40-board-calendar/data-model.md`, with `nullOnDelete`
- [X] T005 Update `app/Models/Calendar.php` fillable, casts, and `board()` relation for `Calendar.board_id` in `specs/40-board-calendar/data-model.md`
- [X] T006 [P] Add `calendars()` on `app/Models/Board.php` for calendars assigned through `Calendar.board_id`
- [X] T007 Create `app/Services/Calendar/CalendarVisibility.php` to derive one audience from `Calendar.board_id`, `Calendar.members_only`, and `Calendar.public` as defined in `specs/40-board-calendar/data-model.md`
- [X] T008 In `app/Services/Calendar/CalendarVisibility.php`, treat a board term as current only when `Board membership.term_end_date` in `specs/40-board-calendar/data-model.md` is null or on/after today
- [X] T009 Update `database/factories/CalendarFactory.php` so new calendars default `Calendar.board_id` to null
- [X] T010 Run `php artisan migrate` and confirm existing calendars still have a null `Calendar.board_id`

**Checkpoint**: Foundation ready. User story work can start.

---

## Phase 3: User Story 1 - Assign a calendar to a board (Priority: P1) 🎯 MVP

**Goal**: Staff assign a calendar to one board. Current board members can see it. Other members cannot.

**Independent Test**: Create a board calendar, sign in as a current board member and see it, then sign in as a non-board member and confirm it is hidden.

### Tests for User Story 1

> Write these tests first and confirm they fail before implementation

- [X] T011 [P] [US1] Add failing tests in `tests/Feature/BoardCalendarTest.php` for staff saving `Calendar.board_id`, a current board member seeing the calendar, and a non-board member being denied

### Implementation for User Story 1

- [X] T012 [US1] Validate create/update in `app/Http/Controllers/CalendarController.php` so `Calendar.board_id` must exist and cannot be combined with true `Calendar.public` or `Calendar.members_only` (`specs/40-board-calendar/data-model.md`)
- [X] T013 [US1] Pass the board list and current `Calendar.board_id` from `app/Http/Controllers/CalendarController.php` to the create, edit, and show pages
- [X] T014 [P] [US1] Add the board audience control to `resources/js/pages/calendars/create.tsx`, writing `Calendar.board_id` and clearing `Calendar.public` and `Calendar.members_only`
- [X] T015 [P] [US1] Add the same board audience control to `resources/js/pages/calendars/edit.tsx`
- [X] T016 [US1] Show the assigned board name on `resources/js/pages/calendars/show.tsx` and `resources/js/pages/calendars/index.tsx`
- [X] T017 [US1] Let a signed-in current board member load that calendar on `/calendar` by using `app/Services/Calendar/CalendarVisibility.php` from `app/Http/Controllers/PublicCalendarController.php`
- [X] T018 [US1] Run `php artisan test --filter=BoardCalendarTest` and confirm the US1 cases pass

**Checkpoint**: User Story 1 works on its own. This is the MVP.

---

## Phase 4: User Story 2 - Keep board events off public and member-wide views (Priority: P1)

**Goal**: Board events stay hidden from visitors, the public calendar, member-wide lists, and ended terms. Existing public and members-only calendars stay unchanged.

**Independent Test**: Put an event on a board calendar, then check a visitor, a non-board member, and a former board member. None of them see it.

### Tests for User Story 2

- [X] T019 [P] [US2] Add failing tests in `tests/Feature/BoardCalendarTest.php` for visitor denial, public-feed denial, ended `Board membership.term_end_date`, and unchanged public / members-only calendars

### Implementation for User Story 2

- [X] T020 [US2] Keep `Calendar::scopePubliclyVisible` and `Calendar::scopeVisibleToMembers` in `app/Models/Calendar.php` excluding rows with `Calendar.board_id` set
- [X] T021 [US2] Keep `Event::scopePubliclyVisible` and `Event::scopeVisibleToMembers` in `app/Models/Event.php` excluding events whose calendar has `Calendar.board_id` set
- [X] T022 [US2] Deny guest registration and public event pages for board-calendar events in `app/Http/Controllers/PublicCalendarController.php`
- [X] T023 [US2] Keep `app/Http/Controllers/CalendarFeedController.php` public feeds limited to calendars with null `Calendar.board_id` and publicly visible flags
- [X] T024 [US2] On board delete, rely on `Calendar.board_id` `nullOnDelete` so the calendar becomes administrators-only, and show that state on `resources/js/pages/calendars/show.tsx`
- [X] T025 [US2] Run `php artisan test --filter=BoardCalendarTest` and `php artisan test --filter=PublicCalendarTest`

**Checkpoint**: User Stories 1 and 2 both hold. Board events do not leak.

---

## Phase 5: User Story 3 - Board member finds the calendar without admin access (Priority: P2)

**Goal**: A current board member with no events permission can open the board calendar from the member board page and cannot edit it.

**Independent Test**: Sign in as a board member with no staff calendar permission and open the calendar from `/member/boards/{id}`.

### Tests for User Story 3

- [X] T026 [P] [US3] Add failing tests in `tests/Feature/BoardCalendarTest.php` for the member board page listing, the `/calendar` link, member-feed inclusion, and refused admin calendar edits

### Implementation for User Story 3

- [X] T027 [US3] Load calendars for the current board in `app/Http/Controllers/Member/BoardController.php` using current `Board membership.term_end_date` and `Calendar.board_id`
- [X] T028 [US3] Show those calendars and `/calendar?calendar={slug}` links on `resources/js/pages/member/boards/show.tsx`
- [X] T029 [US3] Include listed board-calendar events in the member feed in `app/Http/Controllers/CalendarFeedController.php` only for a member with a current term on that `Calendar.board_id`
- [X] T030 [US3] Confirm `routes/admin.php` still gates `/admin/calendars` with the events permission so a board member cannot create or edit the calendar
- [X] T031 [US3] Run `php artisan test --filter=BoardCalendarTest` and confirm the US3 cases pass

**Checkpoint**: A board member can find the calendar without staff access.

---

## Phase 6: User Story 4 - Docs and screens describe the real choices (Priority: P2)

**Goal**: Help pages and calendar forms name public, members only, administrators only, and a named board. The "specific users" promise is gone.

**Independent Test**: Read the calendar help page and the create-calendar form. Every named audience can be chosen and behaves as described.

### Tests for User Story 4

- [X] T032 [P] [US4] Add a failing test in `tests/Feature/BoardCalendarTest.php` that the create form accepts a board audience and that `public/user-docs/calendars.html` no longer says "specific users"

### Implementation for User Story 4

- [X] T033 [US4] Update `public/user-docs/calendars.html` so Private means administrators only, and add the board audience with `Calendar.board_id`
- [X] T034 [P] [US4] Update visibility copy on `resources/js/pages/calendars/create.tsx`, `resources/js/pages/calendars/edit.tsx`, and `resources/js/pages/calendars/show.tsx` to match the four audiences
- [X] T035 [US4] Add `Auditable` to `app/Models/Calendar.php` so a change to `Calendar.board_id`, `Calendar.public`, or `Calendar.members_only` is recorded
- [X] T036 [US4] Run `php artisan test --filter=BoardCalendarTest` and confirm the US4 cases pass

**Checkpoint**: Docs, form, and stored audience tell the same story.

---

## Phase 7: Polish & Cross-Cutting Concerns

**Purpose**: Finish the paths that touch more than one story

- [X] T037 [P] Add calendar audience labels to the existing translation files used by `resources/js/pages/calendars/create.tsx` if those pages already translate visibility strings
- [X] T038 Confirm a person on two boards sees both board calendars, covered by `tests/Feature/BoardCalendarTest.php`
- [X] T039 Confirm a board with no current members can still be assigned, covered by `tests/Feature/BoardCalendarTest.php`
- [X] T040 Run the scenarios in `specs/40-board-calendar/quickstart.md` in the browser: admin assign, board member view, non-member denial, visitor denial
- [X] T041 Run `php artisan test --filter=BoardCalendarTest` and `php artisan test --filter=PublicCalendarTest` once more
- [X] T042 Run `npm run lint` if calendar page TypeScript changed

---

## Dependencies & Execution Order

### Phase Dependencies

- **Phase 1 Setup**: No dependencies
- **Phase 2 Foundational**: Depends on Phase 1. Blocks every user story
- **Phase 3 US1**: Depends on Phase 2. MVP
- **Phase 4 US2**: Depends on Phase 2 and the US1 assignment path
- **Phase 5 US3**: Depends on Phase 2 and US1 visibility on `/calendar`
- **Phase 6 US4**: Depends on US1 form fields existing
- **Phase 7 Polish**: Depends on the stories being delivered

### User Story Dependencies

- **US1 (P1)**: After Foundational. No other story required
- **US2 (P1)**: After Foundational. Uses the US1 board calendar to prove leaks are closed
- **US3 (P2)**: After US1, because the board page links to the calendar US1 makes visible
- **US4 (P2)**: After US1, because the form must already offer the board audience

### Within Each User Story

- Tests first, and they must fail
- Model and visibility rules before controllers
- Controllers before pages
- Story checkpoint before the next priority

### Parallel Opportunities

- T003 can run with T001–T002
- T006 can run with T005
- T014 and T015 can run together after T013
- T019 can be written while US1 implementation is underway, but US2 implementation waits for T020's model scopes
- T034 can run with T033

---

## Parallel Example: User Story 1

```bash
# After T013, the two form pages can move together:
Task: "T014 [US1] Add the board audience control to resources/js/pages/calendars/create.tsx"
Task: "T015 [US1] Add the same board audience control to resources/js/pages/calendars/edit.tsx"
```

---

## Implementation Strategy

### MVP First (User Story 1 Only)

1. Complete Phase 1: Setup
2. Complete Phase 2: Foundational
3. Complete Phase 3: User Story 1
4. Stop and validate US1 independently
5. Do not close issue 40 on US1 alone: US2 still has to keep the events private

### Incremental Delivery

1. Setup + Foundational → audience storage ready
2. US1 → staff can assign a board calendar and a current member can see it
3. US2 → visitors, other members, and ended terms cannot see it
4. US3 → board members can find it without staff access
5. US4 → docs and screens match the product
6. Polish → quickstart, lint, remaining edge cases

### Issue 40 close rule

Issue 40 closes only after US1–US4 are done. A docs change without board
assignment does not close it.

---

## Notes

- [P] tasks = different files, no dependencies
- [Story] label maps task to a spec user story
- Cite `specs/40-board-calendar/data-model.md` when a task touches `Calendar.board_id`, `Calendar.public`, `Calendar.members_only`, or `Board membership.term_end_date`
- Check the browser after the form and board-page tasks
