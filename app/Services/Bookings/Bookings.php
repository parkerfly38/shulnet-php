<?php

namespace App\Services\Bookings;

use App\Exceptions\BookingException;
use App\Models\BookableResource;
use App\Models\Booking;
use App\Models\Member;
use App\Services\MemberDirectory\DirectoryPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a booking. Whatever makes a booking approved first locks its resource and then looks for another
 * approved one at that time, so two can't be approved at the same moment.
 */
class Bookings
{
    public function __construct(private readonly Availability $availability, private readonly BookingCharge $charge) {}

    /**
     * A member asks for a time. It isn't held until the office approves it.
     *
     * @param  array{title: string, starts_at: string, ends_at: string, notes?: string|null}  $details
     *
     * @throws BookingException
     */
    public function request(BookableResource $resource, Member $member, array $details): Booking
    {
        return DB::transaction(function () use ($resource, $member, $details) {
            $resource = $this->lock($resource->id);
            [$start, $end] = $this->times($details);

            if (! $resource->is_active || ! DirectoryPolicy::isEligible($member)) {
                throw new BookingException(__('You can\'t request this. Please contact the office.'));
            }
            if ($problem = $this->availability->problem($resource, $start, $end)) {
                throw new BookingException($problem);
            }
            if ($this->conflict($resource, $start, $end)) {
                throw new BookingException($resource->buffer_minutes
                    ? __('That time is already booked, or too close to another booking. :count minutes are kept free between bookings.', ['count' => $resource->buffer_minutes])
                    : __('That time is already booked. Please choose another.'));
            }
            if ($resource->bookings()->where('member_id', $member->id)->where('status', Booking::PENDING)->overlapping($start, $end)->exists()) {
                throw new BookingException(__('You have already requested this for that time.'));
            }

            return $this->create($resource, $member, $details, Booking::PENDING, (float) $resource->fee);
        });
    }

    /**
     * The office books directly, for a member or the synagogue. Opening hours and the other limits don't apply.
     *
     * @param  array{title: string, starts_at: string, ends_at: string, notes?: string|null}  $details
     *
     * @throws BookingException
     */
    public function book(BookableResource $resource, ?Member $member, array $details, float $fee): Booking
    {
        return DB::transaction(function () use ($resource, $member, $details, $fee) {
            $resource = $this->lock($resource->id);
            [$start, $end] = $this->times($details);
            $this->requireFree($resource, $start, $end);

            $booking = $this->create($resource, $member, $details, Booking::APPROVED, $fee);
            $this->charge->add($booking);

            return $booking;
        });
    }

    /**
     * @param  float  $fee  what to charge, which the office can change from the usual fee
     *
     * @throws BookingException
     */
    public function approve(Booking $booking, float $fee, ?string $note = null): Booking
    {
        return DB::transaction(function () use ($booking, $fee, $note) {
            $resource = $this->lock($booking->bookable_resource_id);
            $booking = $this->lockPending($booking);
            $this->requireFree($resource, $booking->starts_at, $booking->ends_at);

            $booking->setRelation('resource', $resource);
            $booking->update(['status' => Booking::APPROVED, 'fee' => $fee, 'office_note' => $note]);
            $this->charge->add($booking);

            return $booking;
        });
    }

    /** @throws BookingException */
    public function decline(Booking $booking, ?string $note = null): Booking
    {
        return DB::transaction(function () use ($booking, $note) {
            $booking = $this->lockPending($booking);
            $booking->update(['status' => Booking::DECLINED, 'office_note' => $note]);

            return $booking;
        });
    }

    /** Members can cancel until it starts, unless money has been paid or is on its way. */
    public function memberCanCancel(Booking $booking): bool
    {
        return in_array($booking->status, [Booking::PENDING, Booking::APPROVED], true)
            && $booking->starts_at->gt(Availability::now())
            && $this->charge->isRemovable($booking);
    }

    /**
     * Free the time, and take an unpaid fee off the invoice.
     *
     * @return bool false if a charge was left for the office to refund or adjust
     *
     * @throws BookingException
     */
    public function cancel(Booking $booking, bool $byOffice = false): bool
    {
        return DB::transaction(function () use ($booking, $byOffice) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            // Locked, so a payment arriving now is either seen here or finds the charge gone.
            $booking->setRelation('invoice', $booking->invoice()->lockForUpdate()->first());

            if (! in_array($booking->status, [Booking::PENDING, Booking::APPROVED], true)) {
                throw new BookingException(__('This booking has already been declined or cancelled.'));
            }
            if (! $byOffice && ! $this->memberCanCancel($booking)) {
                throw new BookingException(__('Please contact the office to cancel this booking.'));
            }

            $removed = $this->charge->remove($booking);
            $booking->update(['status' => Booking::CANCELLED]);

            return $removed;
        });
    }

    /** An approved booking that a new one at this time would clash with, counting the free time kept between two. */
    public function conflict(BookableResource $resource, CarbonImmutable $start, CarbonImmutable $end): ?Booking
    {
        return $resource->bookings()
            ->where('status', Booking::APPROVED)
            ->overlapping($start->subMinutes($resource->buffer_minutes), $end->addMinutes($resource->buffer_minutes))
            ->orderBy('starts_at')
            ->first();
    }

    private function requireFree(BookableResource $resource, CarbonImmutable $start, CarbonImmutable $end): void
    {
        if ($conflict = $this->conflict($resource, $start, $end)) {
            $message = __('This clashes with ":title", :when.', ['title' => $conflict->title, 'when' => $conflict->when()]);
            // Otherwise a time right after another booking looks free.
            if ($resource->buffer_minutes) {
                $message .= ' '.__(':count minutes are kept free between bookings.', ['count' => $resource->buffer_minutes]);
            }

            throw new BookingException($message);
        }
    }

    private function lock(int $resourceId): BookableResource
    {
        return BookableResource::whereKey($resourceId)->lockForUpdate()->firstOrFail();
    }

    private function lockPending(Booking $booking): Booking
    {
        $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

        if ($booking->status !== Booking::PENDING) {
            throw new BookingException(__('This request has already been answered or cancelled.'));
        }

        return $booking;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function times(array $details): array
    {
        return [CarbonImmutable::parse($details['starts_at']), CarbonImmutable::parse($details['ends_at'])];
    }

    private function create(BookableResource $resource, ?Member $member, array $details, string $status, float $fee): Booking
    {
        [$start, $end] = $this->times($details);

        return Booking::create([
            'bookable_resource_id' => $resource->id,
            'member_id' => $member?->id,
            'title' => $details['title'],
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
            'fee' => $fee,
            'notes' => $details['notes'] ?? null,
        ])->setRelation('resource', $resource);
    }
}
