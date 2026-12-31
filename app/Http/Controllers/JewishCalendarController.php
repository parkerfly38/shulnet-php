<?php

namespace App\Http\Controllers;

use App\Services\JewishCalendar\JewishCalendar;
use App\Services\SettingsService;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Zmanim, holidays and parsha for the mobile app and other websites, and as an embeddable widget. No login needed. */
#[Group(name: 'Jewish Calendar API')]
class JewishCalendarController extends Controller
{
    public function __construct(private readonly JewishCalendar $calendar) {}

    /**
     * Get Zmanim, Holidays and Parsha
     *
     * For one date (`date`, Y-m-d), or today at the synagogue. `zmanim`, `candle_lighting` and `havdalah`
     * are null until the synagogue's latitude and longitude are entered in Settings.
     */
    public function show(Request $request): JsonResponse
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before:2200-01-01']);

        return response()->json($this->calendar->summary($request->input('date')));
    }

    /** Today's times and this week's Shabbat, for an iframe on the congregation's website. */
    public function widget(SettingsService $settings)
    {
        return response()->view('calendar.zmanim-widget', [
            'title' => $settings->organizationName(),
            'calendar' => $this->calendar->summary(),
        ]);
    }
}
