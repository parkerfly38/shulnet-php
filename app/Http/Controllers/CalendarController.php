<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\Calendar;
use App\Services\Calendar\CalendarVisibility;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Dedoc\Scramble\Attributes\Group;

#[Group('Synagogue Management')]

class CalendarController extends Controller
{
    /**
     * Display a listing of calendars.
     */
    public function index(Request $request)
    {
        $search = $request->get('search');
        $perPage = $request->get('per_page', 15);

        $query = Calendar::query()
            ->with('board:id,name')
            ->select([
                'id', 'name', 'slug', 'members_only', 'public', 'board_id',
                'created_at', 'updated_at',
            ])
            ->orderBy('name');

        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        $calendars = $query->paginate($perPage);

        return Inertia::render('calendars/index', [
            'calendars' => $calendars,
            'filters' => [
                'search' => $search,
            ],
        ]);
    }

    /**
     * Show the form for creating a new calendar.
     */
    public function create()
    {
        return Inertia::render('calendars/create', [
            'boards' => $this->boardOptions(),
        ]);
    }

    /**
     * Store a newly created calendar in storage.
     */
    public function store(Request $request)
    {
        $validated = $this->validatedAudience($request);

        Calendar::create($validated);

        return redirect('/admin/calendars')
            ->with('success', 'Calendar created successfully.');
    }

    /**
     * Display the specified calendar.
     */
    public function show(Calendar $calendar, CalendarVisibility $visibility)
    {
        $calendar->load('board:id,name');

        return Inertia::render('calendars/show', [
            'calendar' => $calendar,
            'audience' => $visibility->audienceLabel($calendar),
            'links' => $calendar->isPubliclyVisible() ? [
                'page' => route('public-calendar.index', ['calendar' => $calendar->slug]),
                'feed' => route('public-calendar.feed', $calendar->slug),
                'widget' => route('public-calendar.widget', ['calendar' => $calendar->slug]),
            ] : null,
        ]);
    }

    /** Validation for the create and edit forms. A blank slug is made from the name. */
    private function formRules(?Calendar $calendar = null): array
    {
        return [
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:100', 'alpha_dash:ascii', Rule::unique('calendars', 'slug')->ignore($calendar?->id)],
            'description' => 'nullable|string|max:1000',
            'members_only' => 'boolean',
            'public' => 'boolean',
            'board_id' => ['nullable', 'integer', Rule::exists('boards', 'id')],
        ];
    }

    /** @return array<string, mixed> */
    private function validatedAudience(Request $request, ?Calendar $calendar = null): array
    {
        $validated = $request->validate($this->formRules($calendar));
        $validated['board_id'] = $validated['board_id'] ?? null;
        $validated['public'] = (bool) ($validated['public'] ?? false);
        $validated['members_only'] = (bool) ($validated['members_only'] ?? false);

        if ($validated['board_id'] && ($validated['public'] || $validated['members_only'])) {
            throw ValidationException::withMessages([
                'board_id' => 'A board calendar cannot also be public or members only.',
            ]);
        }

        return $validated;
    }

    /** @return list<array{id: int, name: string}> */
    private function boardOptions(): array
    {
        return Board::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Board $board) => ['id' => $board->id, 'name' => $board->name])
            ->all();
    }

    /**
     * Show the form for editing the specified calendar.
     */
    public function edit(Calendar $calendar)
    {
        return Inertia::render('calendars/edit', [
            'calendar' => $calendar,
            'boards' => $this->boardOptions(),
        ]);
    }

    /**
     * Update the specified calendar in storage.
     */
    public function update(Request $request, Calendar $calendar)
    {
        $validated = $this->validatedAudience($request, $calendar);

        $calendar->update($validated);

        return redirect('/admin/calendars')
            ->with('success', 'Calendar updated successfully.');
    }

    /**
     * Remove the specified calendar from storage.
     */
    public function destroy(Calendar $calendar)
    {
        $calendar->delete();

        return redirect('/admin/calendars')
            ->with('success', 'Calendar deleted successfully.');
    }

    /**
     *  Get a paginated list of calendars
     *
     * @group Calendars
     *
     * @authenticated
     */
    public function apiIndex(Request $request)
    {
        $search = $request->get('search');
        $membersOnly = $request->get('members_only');
        $public = $request->get('public');
        $perPage = $request->get('per_page', 15);

        $query = Calendar::query()
            ->withCount('events')
            ->orderBy('name');

        if ($search) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($membersOnly !== null) {
            $query->where('members_only', $membersOnly);
        }

        if ($public !== null) {
            $query->where('public', $public);
        }

        $calendars = $query->paginate($perPage);

        return response()->json($calendars);
    }

    /**
     *  Get a single calendar
     *
     * @group Calendars
     *
     * @authenticated
     */
    public function apiShow(Calendar $calendar)
    {
        $calendar->loadCount('events');

        return response()->json([
            'data' => $calendar,
        ]);
    }

    /**
     *  Create a new calendar
     *
     * @group Calendars
     *
     * @authenticated
     */
    public function apiStore(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'members_only' => 'boolean',
            'public' => 'boolean',
        ]);

        $calendar = Calendar::create($validated);
        $calendar->loadCount('events');

        return response()->json([
            'data' => $calendar,
            'message' => 'Calendar created successfully.',
        ], 201);
    }

    /**
     *  Update an existing calendar
     *
     * @group Calendars
     *
     * @authenticated
     */
    public function apiUpdate(Request $request, Calendar $calendar)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'members_only' => 'boolean',
            'public' => 'boolean',
        ]);

        $calendar->update($validated);
        $calendar->loadCount('events');

        return response()->json([
            'data' => $calendar,
            'message' => 'Calendar updated successfully.',
        ]);
    }

    /**
     *  Delete a calendar
     *
     * @group Calendars
     *
     * @authenticated
     */
    public function apiDestroy(Calendar $calendar)
    {
        // Check if calendar has events
        if ($calendar->events()->count() > 0) {
            return response()->json([
                'message' => 'Cannot delete calendar with existing events.',
            ], 422);
        }

        $calendar->delete();

        return response()->json([
            'message' => 'Calendar deleted successfully.',
        ]);
    }
}
