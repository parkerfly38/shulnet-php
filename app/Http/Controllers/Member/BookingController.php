<?php

namespace App\Http\Controllers\Member;

use App\Exceptions\BookingException;
use App\Http\Controllers\BookingController as OfficeController;
use App\Http\Controllers\Controller;
use App\Models\BookableResource;
use App\Models\Booking;
use App\Models\Member;
use App\Services\Bookings\Availability;
use App\Services\Bookings\Bookings;
use App\Services\Bookings\MonthGrid;
use App\Services\MemberDirectory\DirectoryPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Booking rooms and items in the member portal. Members see when something is booked, never by whom or what for. */
class BookingController extends Controller
{
    public function __construct(private readonly Bookings $bookings) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return $this->noMember();
        }

        return Inertia::render('member/bookings/index', [
            'resources' => BookableResource::where('is_active', true)->orderBy('kind', 'desc')->orderBy('name')->get()
                ->map(fn (BookableResource $resource) => $resource->only(['id', 'name', 'kind', 'description', 'fee'])),
            'mine' => $this->mine($member),
        ]);
    }

    public function show(Request $request, BookableResource $resource): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return $this->noMember();
        }
        abort_unless($resource->is_active, 404);
        $grid = MonthGrid::fromInput($request->input('month'));

        return Inertia::render('member/bookings/show', [
            'resource' => $resource->only([
                'id', 'name', 'kind', 'description', 'weekly_hours', 'notice_days', 'advance_days', 'max_hours',
                'buffer_minutes', 'allows_overnight', 'fee',
            ]),
            'canRequest' => DirectoryPolicy::isEligible($member),
            'month' => $grid->month,
            'today' => Availability::now()->toDateString(),
            'booked' => $resource->bookings()
                ->where('status', Booking::APPROVED)
                ->overlapping($grid->from, $grid->to)
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Booking $booking) => [
                    'id' => $booking->id,
                    'start' => $booking->starts_at->format('Y-m-d\TH:i:s'),
                    'end' => $booking->ends_at->format('Y-m-d\TH:i:s'),
                    // Only for the member's own.
                    'title' => $booking->member_id === $member->id ? $booking->title : null,
                ]),
        ]);
    }

    public function store(Request $request, BookableResource $resource): RedirectResponse
    {
        abort_unless($member = $request->user()->member, 403);
        $validated = $request->validate(OfficeController::RULES);

        try {
            $this->bookings->request($resource, $member, $validated);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('member.bookings.index')->with('success', __('Your request was sent. The time is yours once the office approves it.'));
    }

    public function destroy(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->member && $booking->member_id === $request->user()->member->id, 404);

        try {
            $this->bookings->cancel($booking);
        } catch (BookingException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Your booking is cancelled.'));
    }

    /** @return list<array<string, mixed>> what hasn't ended yet, whatever the office answered */
    private function mine(Member $member): array
    {
        return Booking::with(['resource', 'invoice', 'invoiceItem'])
            ->where('member_id', $member->id)
            ->where('status', '!=', Booking::CANCELLED)
            ->where('ends_at', '>=', Availability::now()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')->orderBy('id')
            ->get()
            ->map(fn (Booking $booking) => $booking->only(['id', 'title', 'status', 'fee', 'office_note']) + [
                'start' => $booking->starts_at->format('Y-m-d\TH:i:s'),
                'end' => $booking->ends_at->format('Y-m-d\TH:i:s'),
                'resource' => $booking->resource->name,
                'invoice' => $booking->invoice?->only(['id', 'invoice_number', 'status']),
                'can_cancel' => $this->bookings->memberCanCancel($booking),
            ])
            ->all();
    }

    private function noMember(): RedirectResponse
    {
        return redirect()->route('dashboard')->with('error', __('No member profile found.'));
    }
}
