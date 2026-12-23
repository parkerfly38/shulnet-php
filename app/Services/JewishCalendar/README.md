# Jewish calendar (`App\Services\JewishCalendar`)

Zmanim, holidays and the weekly parsha (issue #93). Everything is calculated here, with no network and no package.

| Class | Does |
|---|---|
| `JewishCalendar` | The way in. `summary($date)` is what every screen shows; also candle lighting and havdalah for a day |
| `Zmanim` | The times of one date at a `Location`, to the second (`->times`) or rounded to the minute (`toArray()`) |
| `Sun` | When the sun is so many degrees below the horizon (NOAA's equations) |
| `Holidays` | Holidays, fasts, Rosh Chodesh and special Shabbatot on a day |
| `Parsha` | The weekly portion, including paired portions |
| `HebrewDay`, `Location` | Values the others take. `Holidays` and `Parsha` need no settings or database |

Shown by `JewishCalendarController` (`GET /api/public/jewish-calendar?date=` and the `/calendar/zmanim` widget) and by
`jewish-calendar-card.tsx` on the admin and member dashboards.

Settings: `site_latitude`, `site_longitude`, `site_timezone`, `jewish_calendar_location` (Israel or diaspora),
`shabbat_candle_lighting_offset` and `havdalah_offset`. Without coordinates there are no times, only holidays and parsha.

## Rules

- Sea level. Dawn is 16.1° below the horizon, misheyakir 11.5° and nightfall 8.5°. Magen Avraham hours run from 72 minutes
  before sunrise to 72 minutes after sunset; the rest are the Gra's, sunrise to sunset.
- Rounded to the minute on the safe side: latest times down, earliest times up. So a time can be a minute off Hebcal's display.
- A time the sun never reaches that day (dawn in a northern summer) is null.
- Candles for a holiday that starts as Shabbat or another holiday ends are lit at the havdalah time.
- The Hebrew date is the daytime one; it doesn't change at sunset.
- A Chanukah day is named for the candles lit that evening.
- A Shabbat with a holiday reading has no parsha.
- Not included: elevation, molad, the start and end of fasts, triennial readings, and Israel's lesser national days.

## Checking against Hebcal

`tests/Unit/Services/JewishCalendarTest.php` compares with answers saved from Hebcal in `tests/Fixtures/hebcal`: every day of
14 Hebrew years, one of each possible length and starting weekday, and zmanim in six cities.

## Why not a package or the Hebcal API

The API would stop working offline and send every page view's lookup to another service. `zachweix/php-zmanim` (LGPL) works
offline, but PHP's calendar extension already converts the dates, and what is left is small enough to own and test.
