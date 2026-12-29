<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Exceptions\BookingException;
use App\Models\BookableResource;
use App\Models\Booking;
use App\Models\Member;
use App\Services\Bookings\Availability;
use App\Services\Bookings\Bookings;
use App\Services\Bookings\DecisionNotice;
use App\Services\Bookings\MonthGrid;
use App\Services\MemberDirectory\DirectoryPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The office's side of bookings: the calendar of approved ones, requests to answer, and bookings of its own. */
class BookingController extends Controller
{
    /** What a booking holds, for members and the office alike. */
    public const RULES = [
        'title' => 'required|string|max:255',
        'starts_at' => 'required|date_format:Y-m-d\TH:i',
        'ends_at' => 'required|date_format:Y-m-d\TH:i|after:starts_at',
        'notes' => 'nullable|string|max:2000',
    ];

    public function __construct(private readonly Bookings $bookings, private readonly DecisionNotice $notice) {}

    public function index(Request $request): Response
    {
        $resources = BookableResource::orderBy('name')->get();
        $selected = $request->filled('resource') ? $resources->firstWhere('id', $request->integer('resource')) : null;
        $grid = MonthGrid::fromInput($request->input('month'));

        return Inertia::render('admin/bookings/index', [
            'resources' => $resources->map(fn (BookableResource $resource) => $resource->only(['id', 'name', 'fee', 'gl_account_id'])),
            'selected' => $selected?->id,
            'month' => $grid->month,
            'today' => Availability::now()->toDateString(),
            'bookings' => Booking::with(['resource', 'member', 'invoice'])
                ->where('status', Booking::APPROVED)
                ->when($selected, fn ($query) => $query->where('bookable_resource_id', $selected->id))
                ->overlapping($grid->from, $grid->to)
                ->orderBy('starts_at')->orderBy('id')
                ->get()
                ->map($this->present(...)),
            // For every resource and month, so none is missed.
            'requests' => Booking::with(['resource', 'member', 'invoice'])
                ->where('status', Booking::PENDING)
                ->orderBy('starts_at')->orderBy('id')
                ->get()
                ->map(fn (Booking $booking) => $this->present($booking) + $this->rivals($booking)),
            'members' => DirectoryPolicy::eligible()->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
                ->map(fn (Member $member) => ['id' => $member->id, 'name' => self::name($member)]),
            'canSeeInvoices' => $request->user()->hasPermission(Permission::Finance),
        ]);
    }

    /** A booking the office makes itself, approved at once. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'bookable_resource_id' => 'required|integer|exists:bookable_resources,id',
            'member_id' => 'nullable|integer|exists:members,id',
            'fee' => 'required|numeric|min:0|max:99999999',
        ] + self::RULES);

        try {
            $booking = $this->bookings->book(
                BookableResource::findOrFail($validated['bookable_resource_id']),
                isset($validated['member_id']) ? Member::findOrFail($validated['member_id']) : null,
                $validated,
                (float) $validated['fee'],
            );
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->done($booking, __('Booked.'));
    }

    public function approve(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate(['fee' => 'required|numeric|min:0|max:99999999', 'office_note' => 'nullable|string|max:2000']);

        try {
            $booking = $this->bookings->approve($booking, (float) $validated['fee'], $validated['office_note'] ?? null);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->done($booking, __('Booking approved.'));
    }

    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        $validated = $request->validate(['office_note' => 'nullable|string|max:2000']);

        try {
            $booking = $this->bookings->decline($booking, $validated['office_note'] ?? null);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->done($booking, __('Request declined.'));
    }

    public function cancel(Booking $booking): RedirectResponse
    {
        try {
            $chargeRemoved = $this->bookings->cancel($booking, byOffice: true);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return $this->done($booking->fresh(), $chargeRemoved
            ? __('Booking cancelled.')
            : __('Booking cancelled. Its fee is still on invoice :number, to refund or adjust.', ['number' => $booking->invoice->invoice_number]));
    }

    private function done(Booking $booking, string $message): RedirectResponse
    {
        if (! $this->notice->send($booking)) {
            $message .= ' '.__('The member could not be emailed, so please tell them.');
        }

        return back()->with('success', $message);
    }

    /** @return array{clash: string|null, also_requested: int} what stands in the way of approving a request */
    private function rivals(Booking $booking): array
    {
        return [
            'clash' => $this->bookings->conflict($booking->resource, $booking->starts_at, $booking->ends_at)?->title,
            'also_requested' => $booking->resource->bookings()->where('status', Booking::PENDING)->whereKeyNot($booking->id)
                ->overlapping($booking->starts_at, $booking->ends_at)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(Booking $booking): array
    {
        return $booking->only(['id', 'title', 'fee', 'notes', 'office_note']) + [
            'start' => $booking->starts_at->format('Y-m-d\TH:i:s'),
            'end' => $booking->ends_at->format('Y-m-d\TH:i:s'),
            'resource' => $booking->resource->name,
            'member' => $booking->member ? self::name($booking->member) : null,
            'invoice' => $booking->invoice?->only(['id', 'invoice_number', 'status']),
        ];
    }

    private static function name(Member $member): string
    {
        return trim($member->first_name.' '.$member->last_name);
    }
}
