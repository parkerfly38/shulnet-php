<?php

namespace App\Http\Controllers;

use App\Services\JewishCalendar\JewishCalendar;
use App\Services\LobbyDisplay\DisplayPolicy;
use App\Services\LobbyDisplay\LobbyDisplay;
use App\Services\WorshipSchedule\SchedulePolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** The lobby screen at /tv/{token}, and the office's settings for it. */
class LobbyDisplayController extends Controller
{
    /** The page a TV opens once and leaves open. */
    public function show(string $token, LobbyDisplay $display): Response
    {
        return $this->screen('lobby-display.show', $token, $display);
    }

    /** What that page asks for every few minutes: the same content without the page around it. */
    public function content(string $token, LobbyDisplay $display): Response
    {
        return $this->screen('lobby-display.content', $token, $display);
    }

    public function edit(JewishCalendar $calendar): InertiaResponse
    {
        $token = DisplayPolicy::token();

        return Inertia::render('admin/lobby-display', [
            'settings' => [
                'enabled' => DisplayPolicy::enabled(),
                'layout' => DisplayPolicy::layout(),
                'panels' => DisplayPolicy::panels(),
                'seconds' => DisplayPolicy::seconds(),
                'locale' => DisplayPolicy::locale(),
            ],
            'allPanels' => DisplayPolicy::ALL_PANELS,
            'seconds' => ['min' => DisplayPolicy::MIN_SECONDS, 'max' => DisplayPolicy::MAX_SECONDS],
            // Panels that stay empty until something else is set up
            'ready' => ['zmanim' => $calendar->location() !== null, 'services' => SchedulePolicy::calendar() !== null],
            'address' => $token && DisplayPolicy::enabled() ? route('lobby-display.show', $token) : null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'layout' => ['required', Rule::in(DisplayPolicy::LAYOUTS)],
            'panels' => 'required|array|min:1',
            'panels.*' => ['required', 'distinct', Rule::in(DisplayPolicy::ALL_PANELS)],
            'seconds' => 'required|integer|between:'.DisplayPolicy::MIN_SECONDS.','.DisplayPolicy::MAX_SECONDS,
            'locale' => ['required', Rule::in(array_keys(config('app.supported_locales')))],
        ], ['panels.required' => __('Choose at least one panel.')]);

        DisplayPolicy::save((bool) $validated['enabled'], $validated['layout'], array_values($validated['panels']), (int) $validated['seconds'], $validated['locale']);

        return back()->with('success', __('Lobby display settings saved.'));
    }

    public function resetAddress(): RedirectResponse
    {
        DisplayPolicy::newToken();

        return back()->with('success', __('The lobby display has a new address. Open it on each screen.'));
    }

    private function screen(string $view, string $token, LobbyDisplay $display): Response
    {
        abort_unless(DisplayPolicy::opens($token), 404);
        App::setLocale(DisplayPolicy::locale());

        return response()->view($view, $display->content() + ['token' => $token, 'seconds' => DisplayPolicy::seconds()], 200, [
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
