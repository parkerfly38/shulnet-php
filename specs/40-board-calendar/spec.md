# Feature Specification: Board Calendar Visibility

**Feature Branch**: `fix/40-board-calendar`

**Created**: 2026-12-24

**Status**: Draft

**Input**: User description: "Fix issue 40: How to assign a Calendar to a group of Board members? Documentation says a private calendar is visible to Admin and specific users only. The product must let staff assign a calendar to a board so those board members can see it."

**Issue**: https://github.com/parkerfly38/shulnet-php/issues/40

## User Scenarios & Testing *(mandatory)*

### User Story 1 - Assign a calendar to a board (Priority: P1)

An administrator or other staff member who manages calendars opens a calendar and
assigns it to one board. From that moment, people with a current term on that board
can see the calendar and its events. The rest of the congregation cannot.

**Why this priority**: This is the request in issue 40. Without it, a board has no
calendar of its own.

**Independent Test**: Create a board calendar, sign in as a current member of that
board, and confirm the calendar and its events are visible. Sign in as a member who
is not on that board and confirm they are hidden.

**Acceptance Scenarios**:

1. **Given** a calendar assigned to the Board of Directors, **When** a member with a
   current term on that board opens their calendar view, **Then** they see that
   calendar and its events.
2. **Given** the same calendar, **When** a logged-in member who is not on that board
   opens their calendar view, **Then** they do not see that calendar or its events.
3. **Given** a staff member who can manage calendars, **When** they assign the
   calendar to a board and save, **Then** the calendar shows that board as its
   audience.

---

### User Story 2 - Keep board events off public and member-wide views (Priority: P1)

A board calendar stays hidden from visitors, from the public calendar, from
member-wide event lists, and from anyone whose board term has ended.

**Why this priority**: Assigning a calendar to a board is useful only if the events
stay inside that board.

**Independent Test**: Publish an event on a board calendar, then check the public
calendar, a non-board member, and a former board member. None of them see the event.

**Acceptance Scenarios**:

1. **Given** an event on a board calendar, **When** a visitor opens the public
   calendar, **Then** the event is absent.
2. **Given** a member whose board term ended yesterday, **When** they open their
   calendar view, **Then** the board calendar and its events are absent.
3. **Given** a members-only or public calendar, **When** this feature ships,
   **Then** those calendars keep their current audience.

---

### User Story 3 - Board member finds the calendar without admin access (Priority: P2)

A board member who is not synagogue staff can open the board calendar from the
places they already use: their member portal, and the board page they already
visit. They do not need the staff calendars-and-events permission.

**Why this priority**: Board officers today cannot open the staff calendar screens.
A board calendar that only staff can see does not solve the request.

**Independent Test**: Sign in as a board member with no staff calendar permission
and open the board calendar from the member portal.

**Acceptance Scenarios**:

1. **Given** a board member with no staff calendar permission, **When** they open
   their board page, **Then** they can open the calendar assigned to that board.
2. **Given** the same person, **When** they try to create or edit that calendar,
   **Then** the system refuses.

---

### User Story 4 - Docs and screens describe the real choices (Priority: P2)

The calendar help pages and the calendar form list the audiences the product
actually supports: public, members only, administrators only, and a named board.
The help text no longer says a private calendar can be given to "specific users"
unless that control exists.

**Why this priority**: Issue 40 started because the docs promised a control the
product did not have.

**Independent Test**: Read the calendar help page and the create-calendar form.
Every audience named there can be chosen and behaves as described.

**Acceptance Scenarios**:

1. **Given** the calendar help page, **When** a reader looks up private or board
   visibility, **Then** the page describes only audiences the product enforces.
2. **Given** the create-calendar form, **When** staff choose a board audience,
   **Then** they can pick which board.

---

### Edge Cases

- A person sits on two boards. They see calendars assigned to either board.
- A board has no current members. Staff can still assign the calendar. Nobody
  outside staff can see it until a current member is added.
- A board member has no login. They cannot see the calendar until they have an
  account linked to their member record.
- Staff remove the board assignment. The calendar returns to administrators only,
  unless staff choose another audience.
- A calendar is assigned to a board and also marked public. The board assignment
  does not make a public calendar private; staff must choose one audience.
- The assigned board is deleted. The calendar becomes administrators only, and
  staff are told the previous board is gone.

## Requirements *(mandatory)*

### Functional Requirements

- **FR-001**: Staff who manage calendars MUST be able to assign a calendar to one
  board.
- **FR-002**: A person with a current term on that board MUST be able to see the
  calendar and its events after signing in.
- **FR-003**: A signed-in member who is not a current member of that board MUST NOT
  see the calendar or its events.
- **FR-004**: A visitor who is not signed in MUST NOT see a board calendar or its
  events.
- **FR-005**: A board member MUST be able to open the board calendar without staff
  calendar-management permission.
- **FR-006**: A board member MUST NOT create, edit, or delete the calendar or its
  events unless they also have staff calendar-management permission.
- **FR-007**: Public, members-only, and administrators-only calendars MUST keep
  their current audiences.
- **FR-008**: When a board term ends, that person MUST lose access to the board
  calendar on the next visit.
- **FR-009**: Calendar help pages and calendar forms MUST name only audiences the
  product enforces, including the board audience once it exists.
- **FR-010**: The system MUST record who changed a calendar's audience.

### Key Entities

- **Calendar**: A named group of events, with one audience: public, members only,
  administrators only, or one board.
- **Board**: A named leadership body with members and term dates.
- **Board membership**: The link between a person and a board, including whether
  the term is current.
- **Event**: A dated item that belongs to one calendar and follows that calendar's
  audience.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A staff member can assign a calendar to a board in under 2 minutes
  without leaving the calendar screens.
- **SC-002**: In a test with one board member and one non-board member, the board
  member sees the board calendar and the non-board member does not, on the first
  attempt.
- **SC-003**: A visitor checking the public calendar finds zero events from board
  calendars.
- **SC-004**: After a board term ends, that person no longer sees the board
  calendar on their next signed-in visit.
- **SC-005**: The calendar help page and the calendar form describe the same
  audiences, and a reader can complete the board assignment using only those
  instructions.
- **SC-006**: Issue 40 can be closed because a congregation can give a calendar to
  its board, not because the docs stopped promising that.

## Assumptions

- "Board members" means people with a current term on a Board record, not every
  user who holds the board-officer staff role.
- The first release is view access for the board. Creating and editing events
  stays with staff who already manage calendars.
- Committee calendars are out of scope for this issue.
- A calendar has one audience at a time.
- Existing sign-in and member-portal access stay as they are.
- Staff who already manage calendars can still see every calendar, including
  board calendars.
