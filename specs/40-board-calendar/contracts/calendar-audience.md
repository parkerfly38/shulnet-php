# Contract: Calendar audience

Staff with the events permission create and edit calendars at `/admin/calendars`.

## Write

Create and update accept the existing fields plus optional `board_id`.

| Field | Rule |
|---|---|
| `board_id` | optional integer, must be an existing board |
| `public` | boolean |
| `members_only` | boolean |

Rejected when `board_id` is set and either flag is true.

On success, the stored calendar has exactly one audience as defined in
`data-model.md`.

## Read

Admin calendar show and edit include:

- `board_id`
- `board.name` when assigned
- the derived audience label: Public, Members only, Board: {name}, or
  Administrators only

If `board_id` is null and both flags are false, the label is Administrators only.
If a previously assigned board was deleted, the page says the board is gone and
the calendar is administrators only.

## Unchanged

Public calendar links and feeds appear only when the calendar is publicly
visible. A board calendar does not receive a public feed URL.
