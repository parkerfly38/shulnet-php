# Data Model: Board Calendar Visibility

## Calendar

Existing table `calendars`. New field:

| Field | Type | Rules |
|---|---|---|
| `board_id` | foreign key to `boards.id`, nullable | `Calendar.board_id` is optional. When set, `Calendar.public` MUST be false and `Calendar.members_only` MUST be false. On board delete, set null. |

Unchanged fields used by this feature:

| Field | Type | Rules |
|---|---|---|
| `name` | string | required, max 255 |
| `slug` | string | unique, used in `/calendar?calendar={slug}` |
| `description` | string, nullable | max 1000 |
| `public` | boolean | ignored for audience when `board_id` is set or `members_only` is true |
| `members_only` | boolean | wins over `public` when `board_id` is null |

Audience derived from those fields:

| `board_id` | `members_only` | `public` | Audience |
|---|---|---|---|
| set | false | false | that board |
| null | true | any | members only |
| null | false | true | public |
| null | false | false | administrators only |

Relationships:

- `Calendar` belongs to optional `Board`
- `Calendar` has many `Event`
- `Board` has many `Calendar`

Validation:

- `board_id` must exist in `boards` when present
- `board_id` cannot be combined with `public` true or `members_only` true
- Clearing `board_id` without choosing public or members-only leaves the
  calendar administrators-only

State changes:

- Assign board → administrators-only or other audience becomes board
- Clear board, leave both flags off → administrators-only
- Delete board → `board_id` null, administrators-only

## Board

Existing table `boards`. No new fields.

| Field | Type | Rules |
|---|---|---|
| `id` | integer | referenced by `Calendar.board_id` |
| `name` | string | shown on the calendar form and calendar page |

## Board membership

Existing pivot `board_member`. No new fields.

| Field | Type | Rules |
|---|---|---|
| `board_id` | foreign key | the board |
| `member_id` | foreign key | the person |
| `term_start_date` | date, nullable | informational for this feature |
| `term_end_date` | date, nullable | current when null or `>=` today (`Board membership.term_end_date`) |

A person may have current terms on more than one board. They see every calendar
whose `board_id` matches one of those current terms.

## Event

Existing table `event`. No new fields.

| Field | Type | Rules |
|---|---|---|
| `calendar_id` | foreign key | event follows `Calendar` audience |
| `public` | boolean | listed flag; unlisted events stay hidden from board members |
| `members_only` | boolean | does not grant congregation-wide access when the calendar is a board calendar |

## Member / User

Existing. A board member can see a board calendar only when their user is linked
to a `Member` record that has a current `board_member` row for that board.
