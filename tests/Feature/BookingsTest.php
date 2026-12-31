<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Mail\BookingDecisionMail;
use App\Models\BookableResource;
use App\Models\Booking;
use App\Models\ChartOfAccount;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use App\Services\Bookings\Bookings;
use App\Services\InvoiceReminders\InvoiceKind;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BookingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2027-03-01 15:00:00'); // a Monday
    }

    private function admin(): User
    {
        return User::factory()->create(['roles' => ['admin']]);
    }

    private function member(array $attributes = []): Member
    {
        return Member::factory()->create(['user_id' => User::factory(), 'member_type' => 'member', 'deceased' => false, 'dob' => '1980-01-01', ...$attributes]);
    }

    private function account(): ChartOfAccount
    {
        return ChartOfAccount::firstOrCreate(['account_code' => '4500'], ['account_name' => 'Rentals', 'account_type' => 'revenue', 'is_active' => true]);
    }

    private function room(array $attributes = []): BookableResource
    {
        return BookableResource::create([
            'name' => 'Social Hall', 'kind' => 'room', 'is_active' => true, 'fee' => 0,
            'weekly_hours' => array_fill_keys([0, 1, 2, 3, 4], ['from' => '09:00', 'to' => '21:00']), ...$attributes,
        ])->refresh();
    }

    private function times(string $start, string $end): array
    {
        return ['title' => 'Birthday', 'starts_at' => $start, 'ends_at' => $end];
    }

    private function request(BookableResource $room, Member $member, string $start = '2027-03-08T18:00', string $end = '2027-03-08T20:00')
    {
        return $this->actingAs($member->user)->post("/member/bookings/{$room->id}", $this->times($start, $end));
    }

    private function pending(BookableResource $room, ?Member $member = null, string $start = '2027-03-08T18:00', string $end = '2027-03-08T20:00'): Booking
    {
        return app(Bookings::class)->request($room, $member ?? $this->member(), $this->times($start, $end));
    }

    // --- Double booking

    public function test_two_requests_for_one_time_cannot_both_be_approved(): void
    {
        $room = $this->room();
        $first = $this->pending($room);
        $second = $this->pending($room, null, '2027-03-08T19:00', '2027-03-08T21:00');
        $admin = $this->admin();

        $this->actingAs($admin)->post("/admin/bookings/{$first->id}/approve", ['fee' => 0])->assertSessionHas('success');
        $this->actingAs($admin)->post("/admin/bookings/{$second->id}/approve", ['fee' => 0])->assertSessionHas('error');

        $this->assertSame([Booking::APPROVED, Booking::PENDING], [$first->fresh()->status, $second->fresh()->status]);
    }

    public function test_the_office_cannot_double_book_either(): void
    {
        $room = $this->room();
        $data = ['bookable_resource_id' => $room->id, 'fee' => 0];
        $this->actingAs($this->admin())->post('/admin/bookings', $data + $this->times('2027-03-08T18:00', '2027-03-08T20:00'))->assertSessionHas('success');
        $this->post('/admin/bookings', $data + $this->times('2027-03-08T17:00', '2027-03-08T18:01'))->assertSessionHas('error');

        $this->assertSame(1, Booking::count());
    }

    /** @return array<string, array{string, string, bool}> */
    public static function overlaps(): array
    {
        return [
            'the same time' => ['12:00', '14:00', false],
            'inside it' => ['12:30', '13:00', false],
            'around it' => ['11:00', '15:00', false],
            'over its start' => ['11:00', '12:01', false],
            'over its end' => ['13:59', '15:00', false],
            'right before' => ['11:00', '12:00', true],
            'right after' => ['14:00', '15:00', true],
        ];
    }

    #[DataProvider('overlaps')]
    public function test_members_cannot_request_booked_times(string $start, string $end, bool $allowed): void
    {
        $room = $this->room();
        app(Bookings::class)->book($room, null, $this->times('2027-03-08T12:00', '2027-03-08T14:00'), 0);

        $this->request($room, $this->member(), "2027-03-08T{$start}", "2027-03-08T{$end}")->assertSessionHas($allowed ? 'success' : 'error');
    }

    public function test_time_is_kept_free_between_bookings(): void
    {
        $room = $this->room(['buffer_minutes' => 30]);
        app(Bookings::class)->book($room, null, $this->times('2027-03-08T12:00', '2027-03-08T14:00'), 0);
        $member = $this->member();

        $this->actingAs($this->admin())->post('/admin/bookings', ['bookable_resource_id' => $room->id, 'fee' => 0] + $this->times('2027-03-08T14:00', '2027-03-08T15:00'))
            ->assertSessionHas('error', fn (string $message) => str_contains($message, '30 minutes'));
        $this->request($room, $member, '2027-03-08T14:29', '2027-03-08T16:00')->assertSessionHas('error');
        $this->request($room, $member, '2027-03-08T10:00', '2027-03-08T11:31')->assertSessionHas('error');
        $this->request($room, $member, '2027-03-08T14:30', '2027-03-08T16:00')->assertSessionHas('success');
        $this->request($room, $member, '2027-03-08T10:00', '2027-03-08T11:30')->assertSessionHas('success');
    }

    public function test_only_approved_bookings_hold_a_time_and_only_for_their_resource(): void
    {
        $room = $this->room();
        $bookings = app(Bookings::class);
        $cancelled = $bookings->book($room, null, $this->times('2027-03-08T18:00', '2027-03-08T20:00'), 0);
        $bookings->cancel($cancelled, byOffice: true);
        $bookings->decline($this->pending($room));
        $bookings->book($this->room(['name' => 'Library']), null, $this->times('2027-03-08T18:00', '2027-03-08T20:00'), 0);

        $this->request($room, $this->member())->assertSessionHas('success');
    }

    public function test_the_same_request_twice_is_refused(): void
    {
        $room = $this->room();
        $member = $this->member();

        $this->request($room, $member)->assertSessionHas('success');
        $this->request($room, $member)->assertSessionHas('error');
        $this->assertSame(1, Booking::count());
    }

    // --- Availability

    /** @return array<string, array{array<string, mixed>, string, string, bool}> */
    public static function rules(): array
    {
        return [
            'open hours' => [[], '2027-03-08T09:00', '2027-03-08T21:00', true],
            'before opening' => [[], '2027-03-08T08:59', '2027-03-08T10:00', false],
            'after closing' => [[], '2027-03-08T20:00', '2027-03-08T21:01', false],
            'closed day' => [[], '2027-03-06T12:00', '2027-03-06T13:00', false],
            'passed' => [[], '2027-03-01T14:00', '2027-03-01T16:00', false],
            'later today' => [[], '2027-03-01T16:00', '2027-03-01T17:00', true],
            'too little notice' => [['notice_days' => 3], '2027-03-03T10:00', '2027-03-03T11:00', false],
            'enough notice' => [['notice_days' => 3], '2027-03-04T10:00', '2027-03-04T11:00', true],
            'last day ahead' => [['advance_days' => 7], '2027-03-08T10:00', '2027-03-08T11:00', true],
            'too far ahead' => [['advance_days' => 7], '2027-03-09T10:00', '2027-03-09T11:00', false],
            'longest' => [['max_hours' => 2], '2027-03-08T10:00', '2027-03-08T12:00', true],
            'too long' => [['max_hours' => 2], '2027-03-08T10:00', '2027-03-08T12:01', false],
            'overnight not allowed' => [[], '2027-03-08T10:00', '2027-03-09T10:00', false],
            'over closed days' => [['allows_overnight' => true], '2027-03-04T10:00', '2027-03-07T10:00', true],
            'returned on a closed day' => [['allows_overnight' => true], '2027-03-04T10:00', '2027-03-06T10:00', false],
        ];
    }

    #[DataProvider('rules')]
    public function test_availability_rules(array $attributes, string $start, string $end, bool $allowed): void
    {
        $this->request($this->room($attributes), $this->member(), $start, $end)->assertSessionHas($allowed ? 'success' : 'error');
        $this->assertSame($allowed ? 1 : 0, Booking::count());
    }

    public function test_now_is_the_synagogues_time(): void
    {
        Setting::set('site_timezone', 'America/New_York'); // 10:00 there

        $this->request($this->room(), $this->member(), '2027-03-01T11:00', '2027-03-01T12:00')->assertSessionHas('success');
    }

    public function test_the_office_is_not_held_to_the_rules(): void
    {
        $room = $this->room(['is_active' => false]);

        $this->actingAs($this->admin())->post('/admin/bookings', ['bookable_resource_id' => $room->id, 'fee' => 0] + $this->times('2027-03-06T22:00', '2027-03-07T02:00'))->assertSessionHas('success');
        $this->assertSame(Booking::APPROVED, Booking::sole()->status);
    }

    public function test_who_can_request(): void
    {
        $this->request($this->room(['is_active' => false]), $this->member())->assertSessionHas('error');
        $this->request($this->room(), $this->member(['member_type' => 'former']))->assertSessionHas('error');
        $this->actingAs(User::factory()->create())->post("/member/bookings/{$this->room()->id}", $this->times('2027-03-08T18:00', '2027-03-08T20:00'))->assertForbidden();
        $this->assertSame(0, Booking::count());
    }

    // --- Fees

    public function test_approval_invoices_the_fee_the_office_sets(): void
    {
        $room = $this->room(['fee' => 250, 'gl_account_id' => $this->account()->id]);
        $booking = $this->pending($room);
        $this->assertSame(0, Invoice::count());

        $this->actingAs($this->admin())->post("/admin/bookings/{$booking->id}/approve", ['fee' => 180.50, 'office_note' => 'Enjoy'])->assertSessionHas('success');

        $invoice = Invoice::with('items')->sole();
        $this->assertSame([$booking->member_id, '180.50', '2027-03-08', 'open'], [$invoice->member_id, $invoice->total, $invoice->due_date->toDateString(), $invoice->status]);
        $this->assertSame([$room->gl_account_id, '180.50'], [$invoice->items->sole()->gl_account_id, $invoice->items->sole()->total]);
        $this->assertSame(InvoiceKind::Booking, InvoiceKind::of($invoice));
        $this->assertSame([$invoice->id, '180.50'], [$booking->fresh()->invoice_id, $booking->fresh()->fee]);
        Mail::assertSent(BookingDecisionMail::class, fn (BookingDecisionMail $mail) => $mail->hasTo($booking->member->email)
            && str_contains($mail->render(), $invoice->invoice_number) && str_contains($mail->render(), 'Enjoy'));
    }

    public function test_no_fee_makes_no_invoice(): void
    {
        app(Bookings::class)->approve($this->pending($this->room()), 0);

        $this->assertSame(0, Invoice::count());
    }

    public function test_a_fee_needs_an_account_and_a_member(): void
    {
        $booking = $this->pending($this->room());
        $this->actingAs($this->admin())->post("/admin/bookings/{$booking->id}/approve", ['fee' => 10])->assertSessionHas('error');
        $this->assertSame(Booking::PENDING, $booking->fresh()->status);

        $room = $this->room(['gl_account_id' => $this->account()->id]);
        $this->post('/admin/bookings', ['bookable_resource_id' => $room->id, 'fee' => 10] + $this->times('2027-03-08T18:00', '2027-03-08T20:00'))->assertSessionHas('error');
        $this->assertSame([1, 0], [Booking::count(), Invoice::count()]);
    }

    // --- Cancelling

    private function charged(): Booking
    {
        $room = $this->room(['fee' => 100, 'gl_account_id' => $this->account()->id]);

        return app(Bookings::class)->approve($this->pending($room), 100)->fresh();
    }

    public function test_cancelling_frees_the_time_and_cancels_an_unpaid_invoice(): void
    {
        $booking = $this->charged();

        $this->actingAs($booking->member->user)->delete("/member/bookings/{$booking->id}")->assertSessionHas('success');

        $this->assertSame(Booking::CANCELLED, $booking->fresh()->status);
        $this->assertSame(['cancelled', '0.00'], [$booking->invoice->fresh()->status, $booking->invoice->fresh()->total]);
        $this->request($booking->resource, $this->member())->assertSessionHas('success');
    }

    public function test_other_lines_on_the_invoice_stay(): void
    {
        $booking = $this->charged();
        InvoiceItem::create(['invoice_id' => $booking->invoice_id, 'description' => 'Cleaning', 'quantity' => 1, 'unit_price' => 40, 'total' => 40, 'sort_order' => 1]);

        $this->assertTrue(app(Bookings::class)->cancel($booking, byOffice: true));
        $this->assertSame(['open', '40.00'], [$booking->invoice->fresh()->status, $booking->invoice->fresh()->total]);
    }

    public function test_a_paid_booking_is_left_to_the_office(): void
    {
        $booking = $this->charged();
        $booking->invoice->update(['amount_paid' => 100, 'status' => 'paid']);

        $this->actingAs($booking->member->user)->delete("/member/bookings/{$booking->id}")->assertSessionHas('error');
        $this->assertSame(Booking::APPROVED, $booking->fresh()->status);

        $this->actingAs($this->admin())->post("/admin/bookings/{$booking->id}/cancel")
            ->assertSessionHas('success', fn (string $message) => str_contains($message, $booking->invoice->invoice_number));
        $this->assertSame([Booking::CANCELLED, 'paid'], [$booking->fresh()->status, $booking->invoice->fresh()->status]);
        Mail::assertSent(BookingDecisionMail::class, 1);
    }

    public function test_members_cancel_only_their_own_and_only_before_it_starts(): void
    {
        $booking = $this->pending($this->room());
        $this->actingAs($this->member()->user)->delete("/member/bookings/{$booking->id}")->assertNotFound();

        Carbon::setTestNow('2027-03-08 18:00:00');
        $this->actingAs($booking->member->user)->delete("/member/bookings/{$booking->id}")->assertSessionHas('error');
        $this->assertSame(Booking::PENDING, $booking->fresh()->status);
    }

    public function test_a_request_is_answered_once(): void
    {
        $booking = $this->pending($this->room());
        $bookings = app(Bookings::class);
        $bookings->cancel($booking);

        $this->expectException(BookingException::class);
        $bookings->approve($booking, 0);
    }

    // --- Screens

    public function test_the_office_calendar_shows_approved_bookings(): void
    {
        $room = $this->room();
        $approved = app(Bookings::class)->approve($this->pending($room), 0);
        $request = $this->pending($room, null, '2027-04-20T10:00', '2027-04-20T11:00');
        app(Bookings::class)->book($room, null, $this->times('2027-04-20T10:30', '2027-04-20T12:00'), 0);

        $this->actingAs($this->admin())->get('/admin/bookings')->assertInertia(fn (Assert $page) => $page
            ->component('admin/bookings/index')
            ->where('month', '2027-03')
            ->has('bookings', 1)
            ->where('bookings.0.id', $approved->id)
            ->where('bookings.0.start', '2027-03-08T18:00:00')
            ->has('requests', 1)
            ->where('requests.0.id', $request->id)
            ->where('requests.0.clash', 'Birthday'));

        $other = $this->room(['name' => 'Library']);
        $this->get("/admin/bookings?resource={$other->id}")->assertInertia(fn (Assert $page) => $page->has('bookings', 0)->has('requests', 1));
        $this->get('/admin/bookings?month=nonsense')->assertInertia(fn (Assert $page) => $page->where('month', '2027-03'));
    }

    public function test_members_see_when_it_is_booked_but_not_by_whom(): void
    {
        $room = $this->room();
        $booking = app(Bookings::class)->approve($this->pending($room), 0);

        $this->actingAs($this->member()->user)->get("/member/bookings/{$room->id}")->assertInertia(fn (Assert $page) => $page
            ->component('member/bookings/show')
            ->where('booked', [['id' => $booking->id, 'start' => '2027-03-08T18:00:00', 'end' => '2027-03-08T20:00:00', 'title' => null]]));
        $this->get('/member/bookings')->assertInertia(fn (Assert $page) => $page->has('resources', 1)->has('mine', 0));

        $this->actingAs($booking->member->user)->get('/member/bookings')->assertInertia(fn (Assert $page) => $page
            ->where('mine.0.status', Booking::APPROVED)->where('mine.0.can_cancel', true));
    }

    public function test_only_staff_with_the_events_permission_manage_bookings(): void
    {
        $this->actingAs($this->member()->user)->get('/admin/bookings')->assertForbidden();
        $this->post('/admin/bookings/'.$this->pending($this->room())->id.'/approve', ['fee' => 0])->assertForbidden();
    }

    public function test_the_office_sets_up_rooms_and_items(): void
    {
        $data = [
            'name' => 'Torah scroll', 'kind' => 'item', 'description' => null, 'is_active' => true,
            'weekly_hours' => ['0' => ['from' => '09:00', 'to' => '12:00']], 'notice_days' => 2, 'advance_days' => null, 'max_hours' => null,
            'buffer_minutes' => 0, 'allows_overnight' => true, 'fee' => 36, 'gl_account_id' => null,
        ];
        $this->actingAs($this->admin())->postJson('/admin/bookings/resources', $data)->assertJsonValidationErrors('gl_account_id');
        $this->postJson('/admin/bookings/resources', ['weekly_hours' => ['0' => ['from' => '12:00', 'to' => '09:00']]] + $data)->assertJsonValidationErrors('weekly_hours.0.to');

        $this->post('/admin/bookings/resources', ['gl_account_id' => $this->account()->id] + $data)->assertSessionHasNoErrors();
        $item = BookableResource::sole();
        $this->assertSame([0 => ['from' => '09:00', 'to' => '12:00']], $item->weekly_hours);

        $this->put("/admin/bookings/resources/{$item->id}", ['weekly_hours' => [], 'fee' => 0] + $data)->assertSessionHasNoErrors();
        $this->assertSame([], $item->fresh()->weekly_hours);

        app(Bookings::class)->book($item, null, $this->times('2027-03-08T18:00', '2027-03-08T20:00'), 0);
        $this->delete("/admin/bookings/resources/{$item->id}")->assertSessionHas('error');
        $this->assertModelExists($item);
    }
}
