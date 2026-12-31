# Lobby display (`App\Services\LobbyDisplay`)

A full-screen page for a TV in the lobby, at `/tv/{token}` (issue #105). Panels take turns, and the page updates itself.

| File | Does |
|---|---|
| `DisplayPolicy` | The settings, and the secret in the address |
| `LobbyDisplay` | `content()` is everything on the screen now, as slides. The only place that decides what may appear |
| `resources/views/lobby-display/show.blade.php` | The page a TV opens: styles and script |
| `resources/views/lobby-display/content.blade.php` | What is replaced at each update, with one view for each panel in `panels/` |

Screen: `LobbyDisplayController` (`/admin/lobby-display`, Settings permission).

To add a panel: its key in `DisplayPolicy::ALL_PANELS`, a method in `LobbyDisplay`, a view in `panels/`, and its name in
`resources/js/components/lobby-display/panel-picker.tsx`.

## What appears

- Visitors see this screen. Announcements are banners for everyone, and events and campaigns are the public ones.
- Service times are everything listed on the service schedule's calendar, as in the weekly email.
- Yahrzeits are the official ones observed in the next seven days, by name. The mourners aren't named.
- The address is the only protection. It works only while the display is on, and "New address" replaces it.
- A long list becomes several slides. A panel with nothing to show has none. Text that still doesn't fit is shrunk.

## Old TVs

- The browser may be ten years old and is never updated. No flexbox, grid, CSS variables, images, `fetch` or JavaScript
  newer than ES5, and no Vite bundle. `LobbyDisplayTest` checks for the likeliest slips.
- The TV's clock and time zone are often wrong. The page shows the server's time and counts on from it.
- The language is a setting, since a TV can't choose one.
- No session or cookies, so a screen doesn't add a session row at every update.

## Running for weeks

- One timer, once a second. Every five minutes it asks for new content and puts it up between slides, replacing the old
  elements, so nothing accumulates.
- After 12 hours, or when ShulNET is upgraded, the page reloads itself. It does so only when the server has just answered,
  because a TV that reloads without a network stays on the browser's error page.
- When an update fails, the last content stays and it asks again every minute. After 15 minutes a line says it isn't connected.
- When the display is off or the address is replaced, the screen goes blank, but it keeps asking and comes back if turned on again.
