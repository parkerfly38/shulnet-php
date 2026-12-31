<?php

namespace App\Http\Controllers;

use App\Models\Calendar;
use App\Models\Donor;
use App\Models\Event;
use App\Models\EventRSVP;
use App\Models\EventTicketType;
use App\Models\Setting;
use App\Services\Calendar\CalendarVisibility;
use App\Services\Events\AllDayEntry;
use App\Services\Events\ICalendar;
use App\Services\PaymentService;
use App\Services\PersonalDates\MemberDates;
use App\Services\SettingsService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The public calendar (/calendar), its embeddable widget, event pages and guest registration.
 *
 * Anonymous visitors see only events that are listed, not members-only, on a calendar that is public
 * and not members-only. A logged-in member also sees members-only calendars and events, and their own dates.
 */
class PublicCalendarController extends Controller
{
    /** Processors whose card form works for someone without a member login (as on the giving page). */
    private const PUBLIC_PROCESSORS = ['stripe', 'authorize_net'];

    private const MAX_TICKETS = 20;

    public function __construct(private readonly CalendarVisibility $visibility) {}

    /** Calendars this visitor may see. */
    private function calendars(Request $request): Builder
    {
        return $this->visibility->calendarsVisibleTo($request->user());
    }

    /** Events this visitor may see. */
    private function events(Request $request): Builder
    {
        return $this->visibility->eventsVisibleTo($request->user());
    }

    public function index(Request $request, MemberDates $dates)
    {
        $calendars = $this->calendars($request)->orderBy('name')->get(['id', 'name', 'slug', 'description', 'members_only']);
        $selected = $request->filled('calendar') ? $calendars->firstWhere('slug', $request->string('calendar')->toString()) : null;
        abort_if($request->filled('calendar') && ! $selected, 404);

        $tz = ICalendar::timezone();
        $today = now($tz);
        $month = $request->filled('month') && preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? Carbon::createFromFormat('Y-m-d', $request->input('month').'-01')->startOfDay()
            : Carbon::create($today->year, $today->month, 1);

        $gridStart = $month->copy()->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);

        $scope = fn (Builder $q) => $selected ? $q->where('calendar_id', $selected->id) : $q;

        $monthEvents = $scope($this->events($request))
            ->with('calendar:id,name,slug')
            ->between($gridStart, $gridEnd)
            ->orderBy('event_start')
            ->get();

        // The member's own dates, which belong to no calendar
        $member = $selected ? null : $request->user()?->member;
        $personal = $member ? $dates->between($member, $gridStart->toImmutable(), $gridEnd->toImmutable()) : [];

        $nowLocal = $today->format('Y-m-d H:i:s');
        $upcoming = $scope($this->events($request))
            ->with('calendar:id,name,slug')
            ->where(fn ($q) => $q->where('event_start', '>=', $nowLocal)->orWhere('event_end', '>=', $nowLocal))
            ->orderBy('event_start')
            ->limit(12)
            ->get();

        return Inertia::render('calendar/index', [
            'calendars' => $calendars->map(fn (Calendar $c) => [
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'members_only' => (bool) $c->members_only,
                'feed' => $c->isPubliclyVisible() ? route('public-calendar.feed', $c->slug) : null,
            ])->values(),
            'selected' => $selected?->slug,
            'month' => $month->format('Y-m'),
            'today' => $today->toDateString(),
            'monthEvents' => $this->present($monthEvents),
            'personalDates' => array_map(fn (AllDayEntry $entry) => [
                'key' => $entry->uid, 'date' => $entry->date->toDateString(), 'title' => $entry->title,
            ], $personal),
            'upcoming' => $this->present($upcoming),
            'memberPortal' => $request->user()?->member ? route('member.events') : null,
        ]);
    }

    /** A small list of upcoming public events, for an iframe on the congregation's website. */
    public function widget(Request $request)
    {
        $calendar = null;
        if ($request->filled('calendar')) {
            $calendar = Calendar::publiclyVisible()->where('slug', $request->string('calendar')->toString())->firstOrFail();
        }

        $limit = max(1, min(25, (int) $request->input('limit', 5)));
        $now = now(ICalendar::timezone())->format('Y-m-d H:i:s');

        $events = Event::publiclyVisible()
            ->when($calendar, fn ($q) => $q->where('calendar_id', $calendar->id))
            ->where(fn ($q) => $q->where('event_start', '>=', $now)->orWhere('event_end', '>=', $now))
            ->orderBy('event_start')
            ->limit($limit)
            ->get();

        return response()->view('calendar.widget', [
            'title' => $calendar?->name ?? app(SettingsService::class)->organizationName(),
            'events' => $events,
            'calendarUrl' => route('public-calendar.index', array_filter(['calendar' => $calendar?->slug])),
        ]);
    }

    public function show(Request $request, Event $event)
    {
        $event = $this->events($request)->with(['calendar', 'ticketTypes', 'series'])->findOrFail($event->id);
        $member = $request->user()?->member;
        $processor = PaymentService::activeProcessor();

        $tickets = $event->ticketTypes->filter(fn (EventTicketType $t) => $t->isAvailable())->values();
        $closedReason = $event->registrationClosedReason();

        return Inertia::render('calendar/event', [
            'event' => $this->present(collect([$event]))[0] + [
                'description' => $event->description,
                'rsvp_message' => $event->rsvp_message,
                'online' => (bool) $event->online,
                'calendar_name' => $event->calendar->name,
                'repeats' => $event->series_id !== null,
                'ics' => route('public-calendar.event-ics', $event),
            ],
            'registration' => [
                'required' => (bool) $event->registration_required,
                'open' => $closedReason === null,
                'closed_reason' => $closedReason,
                // Members-only events are registered for from the member portal.
                'guests_allowed' => $event->isPubliclyVisible(),
                'spots_remaining' => $event->spotsRemaining(),
                'tickets' => $tickets->map(fn (EventTicketType $t) => [
                    'id' => $t->id,
                    'name' => $t->name,
                    'description' => $t->description,
                    'price' => (float) $t->price,
                    'remaining' => $t->remainingQuantity(),
                ]),
                'max_tickets' => self::MAX_TICKETS,
            ],
            'payment' => [
                'enabled' => PaymentService::onlinePaymentsEnabled() && in_array($processor, self::PUBLIC_PROCESSORS, true),
                'processor' => $processor,
                'stripePublicKey' => $processor === 'stripe'
                    ? (Setting::where('key', 'stripe_public_key')->value('value') ?: config('services.stripe.public_key'))
                    : null,
            ],
            'member' => $member ? [
                'first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $member->email, 'phone' => $member->phone1,
            ] : null,
            'thanks' => $request->session()->get('registration_thanks'),
        ]);
    }

    /** One event as an .ics file, for "Add to my calendar". */
    public function eventIcs(Request $request, Event $event)
    {
        $event = $this->events($request)->with('calendar')->findOrFail($event->id);
        $ics = app(ICalendar::class)->build($event->name, collect([$event]), fn (Event $e) => route('public-calendar.event', $e));

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($event->name) ?: 'event').'.ics"',
        ]);
    }

    /**
     * Guest registration: name, email, ticket type and card payment, with no member login.
     * The RSVP is linked to a Donor contact record (or to the member, when a member is logged in).
     */
    public function register(Request $request, Event $event, PaymentService $payments)
    {
        $event = Event::publiclyVisible()->findOrFail($event->id);

        // A filled honeypot means a bot; answer as if it worked and do nothing.
        if (filled($request->input('website'))) {
            return redirect()->route('public-calendar.event', $event);
        }

        if ($reason = $event->registrationClosedReason()) {
            return back()->with('error', $reason);
        }

        $tickets = $event->ticketTypes()->get()->filter(fn (EventTicketType $t) => $t->isAvailable());
        $hasTickets = $event->ticketTypes()->exists();
        $processor = $payments->getActiveProcessor();

        $validated = $request->validate([
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'ticket_type_id' => [Rule::requiredIf($hasTickets), 'nullable', 'integer', Rule::in($tickets->pluck('id')->all())],
            'quantity' => 'required|integer|min:1|max:'.self::MAX_TICKETS,
            'payment_method_id' => 'nullable|string|max:255',
            'card_number' => 'nullable|string|max:25',
            'expiration_date' => 'nullable|string|max:7',
            'cvv' => 'nullable|string|max:4',
        ], [
            'ticket_type_id.in' => 'That ticket type is no longer available.',
        ]);

        $quantity = (int) $validated['quantity'];
        $ticket = $hasTickets ? $tickets->firstWhere('id', (int) $validated['ticket_type_id']) : null;

        if ($ticket && $ticket->remainingQuantity() !== null && $ticket->remainingQuantity() < $quantity) {
            return back()->with('error', 'Not enough tickets are left.');
        }
        if (($spots = $event->spotsRemaining()) !== null && $spots < $quantity) {
            return back()->with('error', $spots === 0 ? 'This event is full.' : "Only {$spots} places are left.");
        }

        $price = $ticket ? round((float) $ticket->price, 2) : 0.0;
        $total = round($price * $quantity, 2);
        $member = $request->user()?->member;
        $reference = null;

        if ($total > 0) {
            if (! PaymentService::onlinePaymentsEnabled() || ! in_array($processor, self::PUBLIC_PROCESSORS, true)) {
                return back()->with('error', 'Online payment is not available. Please contact the office to register.');
            }

            $request->validate([
                'payment_method_id' => Rule::requiredIf($processor === 'stripe'),
                'card_number' => Rule::requiredIf($processor === 'authorize_net'),
                'expiration_date' => Rule::requiredIf($processor === 'authorize_net'),
                'cvv' => Rule::requiredIf($processor === 'authorize_net'),
            ]);

            $result = $payments->processPayment($total, array_filter([
                'description' => Str::limit($event->name, 200).' registration',
                'member_id' => $member?->id,
                'payment_method_id' => $validated['payment_method_id'] ?? null,
                'card_number' => $validated['card_number'] ?? null,
                'expiration_date' => $validated['expiration_date'] ?? null,
                'cvv' => $validated['cvv'] ?? null,
            ]));

            if (! ($result['success'] ?? false)) {
                Log::warning('Guest event registration payment declined for event '.$event->id.': '.($result['error'] ?? 'unknown'));

                return back()->with('error', 'Your payment did not go through: '.($result['error'] ?? 'please check your card details and try again.'));
            }

            $reference = $result['transaction_id'] ?? null;
        }

        $rsvp = DB::transaction(function () use ($event, $ticket, $quantity, $price, $total, $member, $validated, $reference) {
            // Check again under a lock: someone may have taken the last places while the card was charged.
            if ($ticket) {
                $ticket = EventTicketType::lockForUpdate()->find($ticket->id);
                if ($ticket->remainingQuantity() !== null && $ticket->remainingQuantity() < $quantity) {
                    return null;
                }
            }
            if (($spots = $event->spotsRemaining()) !== null && $spots < $quantity) {
                return null;
            }

            $donorId = $member ? null : Donor::findOrCreateFrom([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
            ])->id;

            $rsvp = EventRSVP::create([
                'event_id' => $event->id,
                'member_id' => $member?->id,
                'donor_id' => $donorId,
                'event_ticket_type_id' => $ticket?->id,
                'name' => trim($validated['first_name'].' '.$validated['last_name']),
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'guests' => 0,
                'quantity' => $quantity,
                'ticket_price' => $ticket ? $price : null,
                'total_amount' => $total > 0 ? $total : null,
                'payment_reference' => $reference,
                'notes' => $validated['notes'] ?? null,
                'status' => 'confirmed',
            ]);

            $ticket?->increment('quantity_sold', $quantity);

            return $rsvp;
        });

        if (! $rsvp) {
            if (! $reference) {
                return back()->with('error', 'Sorry, the last places were just taken.');
            }

            $refunded = (bool) ($payments->refundPayment($reference, $total)['success'] ?? false);
            Log::warning('Event '.$event->id.' filled during a guest payment; refund '.($refunded ? 'issued' : 'FAILED').' for '.$reference);

            return back()->with('error', $refunded
                ? 'Sorry, the last places were just taken. Your payment has been refunded.'
                : 'Sorry, the last places were just taken. Please contact the office so we can refund your payment.');
        }

        return redirect()->route('public-calendar.event', $event)->with('registration_thanks', [
            'first_name' => $validated['first_name'],
            'email' => $validated['email'],
            'quantity' => $quantity,
            'total' => $total,
        ]);
    }

    /** The fields the calendar pages show for each event. Times are wall-clock times in the site time zone. */
    private function present(Collection $events): array
    {
        return $events->map(fn (Event $e) => [
            'id' => $e->id,
            'name' => $e->name,
            'tagline' => $e->tagline,
            'start' => $e->startsAt()->format('Y-m-d\TH:i:s'),
            'end' => $e->endsAt()?->format('Y-m-d\TH:i:s'),
            'all_day' => (bool) $e->all_day,
            'location' => $e->location,
            'members_only' => (bool) $e->members_only,
            'calendar' => $e->calendar?->name,
            'registration' => (bool) $e->registration_required,
            'url' => route('public-calendar.event', $e),
        ])->values()->all();
    }
}
