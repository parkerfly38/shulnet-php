# Contract: Board member calendar access

## `/calendar`

| Visitor | Sees |
|---|---|
| Not signed in | public calendars and public listed events only |
| Signed-in member, not on the board | public and members-only calendars; no board calendars |
| Signed-in current member of board B | the rows above, plus calendars assigned to B and their listed events |
| Signed-in member whose term on B ended | same as a member who is not on the board |

`/calendar?calendar={slug}` returns 404 when the visitor may not see that
calendar.

Board events are view-only on this surface. Guest registration stays unavailable
for them.

## Member board page `/member/boards/{board}`

The current board member sees a list of calendars assigned to that board, each
linking to `/calendar?calendar={slug}`.

A person who is not a current member of that board does not receive those
calendar links. Existing board-page authorization stays in place.

## Member iCal feed `/calendar/feeds/member/{token}.ics`

The feed includes listed events from board calendars assigned to boards where
that member has a current term. It does not include those events for any other
token.

## Admin calendar screens

Board members without the events permission cannot open `/admin/calendars` or
change a calendar. Attempts are refused the same way other staff-only pages are
refused.
