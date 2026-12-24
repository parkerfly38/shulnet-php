<?php

namespace App\Http\Controllers;

use App\Actions\Events\ListEvents;
use App\Exports\EventRSVPExport;
use App\Models\Calendar;
use App\Models\Event;
use Carbon\Carbon;
use App\Models\EventSeries;
use App\Services\Events\EventSeriesService;
use App\Services\Events\Recurrence;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;
use Dedoc\Scramble\Attributes\Group;

#[Group(name: 'Synagogue Management')]
class EventController extends Controller
{
    /**
     * Display a listing of events.
     */
    public function index(Request $request, ListEvents $listEvents)
    {
        $search = $request->get('search');
        $calendar = $request->get('calendar');

        $events = $listEvents->handle($search, $calendar, (int) $request->get('per_page', 15))
            ->through(function ($event) {
                return [
                    'id' => $event->id,
                    'title' => $event->name, // Map name to title for frontend
                    'description' => $event->description,
                    'start_date' => $event->event_start, // Map event_start to start_date for frontend
                    'end_date' => $event->event_end, // Map event_end to end_date for frontend
                    'all_day' => $event->all_day,
                    'location' => $event->location,
                    'members_only' => $event->members_only,
                    'calendar' => $event->calendar,
                    'series_id' => $event->series_id,
                    'is_exception' => (bool) $event->is_exception,
                    'created_at' => $event->created_at,
                    'updated_at' => $event->updated_at,
                ];
            });
        $calendars = Calendar::select('id', 'name')->orderBy('name')->get();

        return Inertia::render('events/index', [
            'events' => $events,
            'calendars' => $calendars,
            'filters' => [
                'search' => $search,
                'calendar' => $calendar,
            ],
        ]);
    }

    /**
     * Show the form for creating a new event.
     */
    public function create(Request $request)
    {
        $calendars = Calendar::select('id', 'name', 'members_only', 'public')
            ->orderBy('name')
            ->get();

        $selectedCalendar = $request->get('calendar');

        return Inertia::render('events/create', [
            'calendars' => $calendars,
            'selectedCalendar' => $selectedCalendar,
        ]);
    }

    /**
     * Store a newly created event in storage.
     */
    public function store(Request $request, EventSeriesService $series)
    {
        $validated = $request->validate($this->formRules());
        $attributes = $this->eventAttributes($validated);

        if ($request->boolean('repeat')) {
            // Registration of each occurrence closes when it starts; one fixed window can't fit them all.
            $attributes = array_merge($attributes, ['registration_starts' => null, 'registration_ends' => null]);
            $series->create($attributes, $this->rule($validated));

            return redirect('/admin/events')->with('success', 'Repeating event created.');
        }

        Event::create($attributes);

        return redirect('/admin/events')
            ->with('success', 'Event created successfully.');
    }

    /** Validation shared by create and edit. */
    private function formRules(): array
    {
        return [
            'calendar_id' => 'required|exists:calendars,id',
            'title' => 'required|string|max:255',
            'tagline' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'start_date' => 'required|date_format:Y-m-d',
            'start_time' => 'nullable|date_format:H:i',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'end_time' => 'nullable|date_format:H:i',
            'all_day' => 'boolean',
            'location' => 'nullable|string|max:255',
            'members_only' => 'boolean',
            'public' => 'boolean',
            'registration_required' => 'boolean',
            'registration_starts' => 'nullable|date',
            'registration_ends' => 'nullable|date',
            'maxrsvp' => 'nullable|integer|min:1',
            'allow_guests' => 'boolean',
            'max_guests' => 'nullable|integer|min:0|max:50',
            'repeat' => 'boolean',
            // The repeat fields count only when "repeat" is ticked.
            'frequency' => ['exclude_unless:repeat,true', 'required', Rule::in(EventSeries::FREQUENCIES)],
            'interval' => 'exclude_unless:repeat,true|nullable|integer|min:1|max:30',
            'by_day' => 'exclude_unless:repeat,true|nullable|array',
            'by_day.*' => ['exclude_unless:repeat,true', Rule::in(EventSeries::WEEKDAYS)],
            'monthly_mode' => ['exclude_unless:repeat,true', 'nullable', Rule::in(EventSeries::MONTHLY_MODES)],
            'ends' => ['exclude_unless:repeat,true', 'required', Rule::in(['until', 'count'])],
            'until' => 'exclude_unless:repeat,true|exclude_unless:ends,until|required|date_format:Y-m-d|after_or_equal:start_date',
            'count' => 'exclude_unless:repeat,true|exclude_unless:ends,count|required|integer|min:2|max:'.Recurrence::MAX_OCCURRENCES,
        ];
    }

    /** Model attributes from the validated form. Times are wall-clock times in the site time zone. */
    private function eventAttributes(array $validated): array
    {
        $allDay = (bool) ($validated['all_day'] ?? false);
        $start = Carbon::parse($validated['start_date'].' '.($allDay ? '00:00' : ($validated['start_time'] ?? '00:00')));
        $end = null;

        if (! empty($validated['end_date'])) {
            $end = Carbon::parse($validated['end_date'].' '.($allDay ? '23:59' : ($validated['end_time'] ?? '23:59')));
        } elseif (! $allDay && ! empty($validated['end_time'])) {
            $end = Carbon::parse($validated['start_date'].' '.$validated['end_time']);
        }

        if ($end && $end->lt($start)) {
            throw ValidationException::withMessages(['end_time' => 'The event must end after it starts.']);
        }

        return [
            'calendar_id' => $validated['calendar_id'],
            'name' => $validated['title'],
            'tagline' => $validated['tagline'] ?? null,
            'description' => $validated['description'] ?? null,
            'event_start' => $start->format('Y-m-d H:i:s'),
            'event_end' => $end?->format('Y-m-d H:i:s'),
            'all_day' => $allDay,
            'location' => $validated['location'] ?? null,
            'members_only' => (bool) ($validated['members_only'] ?? false),
            'public' => (bool) ($validated['public'] ?? true),
            'registration_required' => (bool) ($validated['registration_required'] ?? false),
            'registration_starts' => $validated['registration_starts'] ?? null,
            'registration_ends' => $validated['registration_ends'] ?? null,
            'maxrsvp' => $validated['maxrsvp'] ?? null,
            'allow_guests' => (bool) ($validated['allow_guests'] ?? false),
            'max_guests' => $validated['max_guests'] ?? null,
        ];
    }

    /** The repeat rule from the validated form. */
    private function rule(array $validated): array
    {
        $byCount = ($validated['ends'] ?? null) === 'count';

        return [
            'frequency' => $validated['frequency'],
            'interval' => $validated['interval'] ?? 1,
            'by_day' => $validated['by_day'] ?? [],
            'monthly_mode' => $validated['monthly_mode'] ?? 'day_of_month',
            'until' => $byCount ? null : ($validated['until'] ?? null),
            'count' => $byCount ? (int) $validated['count'] : null,
        ];
    }

    /** Form fields for an event, as the create and edit pages use them. */
    private function formData(Event $event): array
    {
        $start = $event->startsAt();
        $end = $event->endsAt();
        $series = $event->series;

        return [
            'id' => $event->id,
            'calendar_id' => $event->calendar_id,
            'title' => $event->name,
            'tagline' => $event->tagline,
            'description' => $event->description,
            'start_date' => $start->toDateString(),
            'start_time' => $event->all_day ? '' : $start->format('H:i'),
            'end_date' => $end?->toDateString() ?? '',
            'end_time' => ($end && ! $event->all_day) ? $end->format('H:i') : '',
            'all_day' => (bool) $event->all_day,
            'location' => $event->location,
            'members_only' => (bool) $event->members_only,
            'public' => (bool) $event->public,
            'registration_required' => (bool) $event->registration_required,
            'registration_starts' => $event->registration_starts ? Carbon::parse($event->registration_starts)->format('Y-m-d\TH:i') : '',
            'registration_ends' => $event->registration_ends ? Carbon::parse($event->registration_ends)->format('Y-m-d\TH:i') : '',
            'maxrsvp' => $event->maxrsvp,
            'allow_guests' => (bool) $event->allow_guests,
            'max_guests' => $event->max_guests,
            'is_exception' => (bool) $event->is_exception,
            'from_service_schedule' => $event->worship_service_id !== null,
            'series' => $series ? $series->toRule() + ['occurrences' => $series->events()->count()] : null,
        ];
    }

    /**
     * Display the specified event.
     */
    public function show(Event $event)
    {
        $event->load(['calendar', 'series', 'rsvps.member', 'rsvps.donor', 'rsvps.ticketType', 'ticketTypes']);

        // Map database fields to frontend expected fields
        $eventData = [
            'id' => $event->id,
            'calendar_id' => $event->calendar_id,
            'title' => $event->name, // Map name to title
            'description' => $event->description,
            'start_date' => $event->event_start, // Map event_start to start_date
            'end_date' => $event->event_end, // Map event_end to end_date
            'all_day' => $event->all_day,
            'location' => $event->location,
            'members_only' => $event->members_only,
            'calendar' => $event->calendar,
            'registration_required' => (bool) $event->registration_required,
            'series_id' => $event->series_id,
            'public_url' => $event->isPubliclyVisible() ? route('public-calendar.event', $event) : null,
            'series' => $event->series ? [
                'rule' => $event->series->toRule(),
                'occurrences' => $event->series->events()->count(),
                'is_exception' => (bool) $event->is_exception,
            ] : null,
            'created_at' => $event->created_at,
            'updated_at' => $event->updated_at,
            'ticket_types' => $event->ticketTypes->map(function ($ticketType) {
                return [
                    'id' => $ticketType->id,
                    'name' => $ticketType->name,
                    'price' => $ticketType->price,
                    'description' => $ticketType->description,
                ];
            }),
            'rsvps' => $event->rsvps->map(function ($rsvp) {
                return [
                    'id' => $rsvp->id,
                    'name' => $rsvp->name,
                    'email' => $rsvp->email,
                    'phone' => $rsvp->phone,
                    'guests' => $rsvp->guests,
                    'quantity' => $rsvp->quantity,
                    'ticket_price' => $rsvp->ticket_price,
                    'total_amount' => $rsvp->total_amount,
                    'status' => $rsvp->status,
                    'notes' => $rsvp->notes,
                    'event_ticket_type_id' => $rsvp->event_ticket_type_id,
                    'is_guest' => $rsvp->donor_id !== null,
                    'payment_reference' => $rsvp->payment_reference,
                    'created_at' => $rsvp->created_at,
                    'member' => $rsvp->member ? [
                        'id' => $rsvp->member->id,
                        'first_name' => $rsvp->member->first_name,
                        'last_name' => $rsvp->member->last_name,
                    ] : null,
                    'ticketType' => $rsvp->ticketType ? [
                        'id' => $rsvp->ticketType->id,
                        'name' => $rsvp->ticketType->name,
                        'price' => $rsvp->ticketType->price,
                    ] : null,
                ];
            }),
        ];

        return Inertia::render('events/show', [
            'event' => $eventData,
        ]);
    }

    /**
     * Show the form for editing the specified event.
     */
    public function edit(Event $event)
    {
        $calendars = Calendar::select('id', 'name', 'members_only', 'public')
            ->orderBy('name')
            ->get();

        return Inertia::render('events/edit', [
            'event' => $this->formData($event),
            'calendars' => $calendars,
        ]);
    }

    /**
     * Update the specified event. For a repeating event, scope "all" edits the whole series
     * (and its repeat rule); scope "this" edits only this occurrence.
     */
    public function update(Request $request, Event $event, EventSeriesService $series)
    {
        $validated = $request->validate($this->formRules() + [
            'scope' => ['nullable', Rule::in(['this', 'all'])],
        ]);
        $attributes = $this->eventAttributes($validated);

        if ($event->series_id && ($validated['scope'] ?? 'this') === 'all') {
            if (! $request->boolean('repeat')) {
                throw ValidationException::withMessages(['repeat' => 'To stop repeating, shorten the series or delete it.']);
            }
            unset($attributes['registration_starts'], $attributes['registration_ends']);
            $series->updateSeries($event, $attributes, $this->rule($validated));

            return redirect('/admin/events')->with('success', 'All events in the series were updated.');
        }

        if (! $event->series_id && $request->boolean('repeat')) {
            $attributes = array_merge($attributes, ['registration_starts' => null, 'registration_ends' => null]);
            $series->makeRecurring($event, $attributes, $this->rule($validated));

            return redirect('/admin/events')->with('success', 'The event now repeats.');
        }

        $series->updateOccurrence($event, $attributes);

        return redirect('/admin/events')
            ->with('success', $event->series_id ? 'This occurrence was updated.' : 'Event updated successfully.');
    }

    /**
     * Remove the specified event from storage.
     */
    public function destroy(Request $request, Event $event, EventSeriesService $series)
    {
        if ($event->series && $request->input('scope') === 'all') {
            $series->deleteSeries($event->series);

            return redirect('/admin/events')->with('success', 'All events in the series were deleted.');
        }

        $series->deleteOccurrence($event);

        return redirect('/admin/events')
            ->with('success', 'Event deleted successfully.');
    }

    /**
     * Export RSVPs for a specific event to Excel.
     */
    public function exportRsvps(Event $event)
    {
        $eventName = preg_replace('/[^A-Za-z0-9\-]/', '_', $event->name);
        
        return Excel::download(
            new EventRSVPExport($event->id),
            'rsvps-' . $eventName . '-' . now()->format('Y-m-d') . '.xlsx'
        );
    }

    /**
     * Get upcoming events within a date range.
     */
    public function upcoming(Request $request)
    {
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        $query = Event::query()
            ->with(['calendar'])
            ->orderBy('event_start', 'asc');

        if ($startDate) {
            $query->where('event_start', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('event_start', '<=', $endDate);
        }

        $events = $query->get();

        return response()->json($events);
    }

    /**
     *  Get a paginated list of events
     *
     * @group Events
     *
     * @authenticated
     */
    public function apiIndex(Request $request)
    {
        $search = $request->get('search');
        $calendar = $request->get('calendar');
        $membersOnly = $request->get('members_only');
        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');
        $perPage = $request->get('per_page', 15);

        $query = Event::query()
            ->with(['calendar'])
            ->orderBy('event_start', 'desc');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($calendar) {
            $query->where('calendar_id', $calendar);
        }

        if ($membersOnly !== null) {
            $query->where('members_only', $membersOnly);
        }

        if ($startDate) {
            $query->where('event_start', '>=', $startDate);
        }

        if ($endDate) {
            $query->where('event_start', '<=', $endDate);
        }

        $events = $query->paginate($perPage);

        return response()->json($events);
    }

    /**
     *  Get a single event
     *
     * @group Events
     *
     * @authenticated
     */
    public function apiShow(Event $event)
    {
        $event->load(['calendar', 'rsvps.member', 'ticketTypes']);

        return response()->json([
            'data' => $event,
        ]);
    }

    /**
     *  Create a new event
     *
     * @group Events
     *
     * @authenticated
     */
    public function apiStore(Request $request)
    {
        $validated = $request->validate([
            'calendar_id' => 'required|exists:calendars,id',
            'name' => 'required|string|max:255',
            'tagline' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'event_start' => 'required|date',
            'event_end' => 'nullable|date|after_or_equal:event_start',
            'all_day' => 'boolean',
            'location' => 'nullable|string|max:255',
            'online' => 'boolean',
            'online_url' => 'nullable|url',
            'members_only' => 'boolean',
            'public' => 'boolean',
            'registration_required' => 'boolean',
            'registration_starts' => 'nullable|date',
            'registration_ends' => 'nullable|date',
            'maxrsvp' => 'nullable|integer|min:0',
            'allow_guests' => 'boolean',
            'max_guests' => 'nullable|integer|min:0',
        ]);

        $event = Event::create($validated);
        $event->load(['calendar', 'ticketTypes']);

        return response()->json([
            'data' => $event,
            'message' => 'Event created successfully.',
        ], 201);
    }

    /**
     *  Update an existing event
     *
     * @group Events
     *
     * @authenticated
     */
    public function apiUpdate(Request $request, Event $event)
    {
        $validated = $request->validate([
            'calendar_id' => 'sometimes|required|exists:calendars,id',
            'name' => 'sometimes|required|string|max:255',
            'tagline' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'event_start' => 'sometimes|required|date',
            'event_end' => 'nullable|date|after_or_equal:event_start',
            'all_day' => 'boolean',
            'location' => 'nullable|string|max:255',
            'online' => 'boolean',
            'online_url' => 'nullable|url',
            'members_only' => 'boolean',
            'public' => 'boolean',
            'registration_required' => 'boolean',
            'registration_starts' => 'nullable|date',
            'registration_ends' => 'nullable|date',
            'maxrsvp' => 'nullable|integer|min:0',
            'allow_guests' => 'boolean',
            'max_guests' => 'nullable|integer|min:0',
        ]);

        $event->update($validated);
        $event->load(['calendar', 'ticketTypes']);

        return response()->json([
            'data' => $event,
            'message' => 'Event updated successfully.',
        ]);
    }

    /**
     *  Delete an event
     *
     * @group Events
     *
     * @authenticated
     */
    public function apiDestroy(Event $event)
    {
        $event->delete();

        return response()->json([
            'message' => 'Event deleted successfully.',
        ]);
    }
}
