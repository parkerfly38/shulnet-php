<?php

namespace Tests\Feature;

use App\Models\AutopayCharge;
use App\Models\Banner;
use App\Models\BasketCampaign;
use App\Models\Booking;
use App\Models\Calendar;
use App\Models\CampaignEmail;
use App\Models\EmailCampaign;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Form;
use App\Models\FundraisingCampaign;
use App\Models\GLBatch;
use App\Models\HtmlAsset;
use App\Models\Invoice;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\MemberRelationship;
use App\Models\MembershipPeriod;
use App\Models\Payment;
use App\Models\Pledge;
use App\Models\Report;
use App\Models\RideRequest;
use App\Models\SeatAssignment;
use App\Models\SeatingChart;
use App\Models\SeatingSeason;
use App\Models\SmsMessage;
use App\Models\StatementSend;
use App\Models\WorshipService;
use App\Models\Yahrzeit;
use App\Services\HonorHistory\HonorHistory;
use App\Services\InvoiceReminders\ReminderPolicy as InvoiceReminderPolicy;
use App\Services\LobbyDisplay\DisplayPolicy;
use App\Services\LobbyDisplay\LobbyDisplay;
use App\Services\MemberDirectory\DirectoryPolicy;
use App\Services\PersonalDates\YahrzeitReview;
use App\Services\Sms\Consents;
use App\Services\Sms\SmsSettings;
use App\Services\WorshipSchedule\SchedulePolicy;
use App\Services\YahrzeitReminders\ReminderPolicy as YahrzeitReminderPolicy;
use Database\Seeders\BookingSeeder;
use Database\Seeders\EventSeriesSeeder;
use Database\Seeders\FundraisingSeeder;
use Database\Seeders\GLBatchSeeder;
use Database\Seeders\HonorHistorySeeder;
use Database\Seeders\LobbyDisplaySeeder;
use Database\Seeders\MemberDirectorySeeder;
use Database\Seeders\MemberTimelineSeeder;
use Database\Seeders\OutreachLogSeeder;
use Database\Seeders\PaymentActivitySeeder;
use Database\Seeders\PersonalDatesSeeder;
use Database\Seeders\PhotoAlbumSeeder;
use Database\Seeders\PurimBasketSeeder;
use Database\Seeders\SeatingSeeder;
use Database\Seeders\ServiceScheduleSeeder;
use Database\Seeders\SignUpSheetSeeder;
use Database\Seeders\TextMessageSeeder;
use Database\Seeders\YahrzeitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Every seeder for one feature. Each works on its own, and adds nothing when run again. */
    private const FEATURE_SEEDERS = [
        ServiceScheduleSeeder::class, EventSeriesSeeder::class, HonorHistorySeeder::class, PersonalDatesSeeder::class,
        MemberDirectorySeeder::class, TextMessageSeeder::class, SignUpSheetSeeder::class, BookingSeeder::class,
        PhotoAlbumSeeder::class, PurimBasketSeeder::class, FundraisingSeeder::class, PaymentActivitySeeder::class,
        OutreachLogSeeder::class, GLBatchSeeder::class, LobbyDisplaySeeder::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Seeding stores the floor plan and album photos.
        $this->fakeStorage('public');
        $this->fakeStorage('local');
        Mail::fake();
    }

    public function test_yahrzeit_seed_is_idempotent(): void
    {
        $this->seed(YahrzeitSeeder::class);
        $this->seed(YahrzeitSeeder::class);

        $this->assertCount(39, Yahrzeit::withCount('members')->get());
        $this->assertSame(6, Member::where('email', 'like', '%.yahrzeit-demo@example.test')->count());
        $this->assertSame(4, MemberRelationship::count());
        $this->assertTrue(Yahrzeit::withCount('members')->get()->every(
            fn (Yahrzeit $yahrzeit) => $yahrzeit->members_count === 3
        ));
    }

    public function test_member_join_dates_are_spread_over_the_past_twelve_months(): void
    {
        $this->seed();

        $dates = Member::orderBy('created_at')->pluck('created_at');

        $this->assertTrue($dates->first()->gte(now()->subMonths(12)->startOfDay()));
        $this->assertTrue($dates->last()->lt(now()));
        $this->assertGreaterThanOrEqual(10, $dates->groupBy(fn ($d) => $d->format('Y-m'))->count());
        $this->assertSame(Member::count(), Member::whereColumn('created_at', 'updated_at')->count());
    }

    public function test_default_seed_includes_contacts_prospects_and_former_members(): void
    {
        $this->seed();

        foreach (['contact', 'prospect', 'former'] as $type) {
            $this->assertGreaterThan(0, Member::where('member_type', $type)->count(), $type);
        }
    }

    public function test_member_timeline_seeder_does_nothing_without_members(): void
    {
        $this->seed(MemberTimelineSeeder::class);

        $this->assertSame(0, Member::count());
    }

    public function test_default_seed_creates_connected_demo_data_for_core_workflows(): void
    {
        $this->seed();

        $this->assertGreaterThanOrEqual(15, Member::count());
        $this->assertGreaterThanOrEqual(15, MembershipPeriod::count());
        $this->assertGreaterThanOrEqual(5, Invoice::count());
        $this->assertGreaterThanOrEqual(1, Payment::where('status', 'completed')->count());
        $this->assertGreaterThanOrEqual(1, Payment::where('status', 'pending')->count());
        $this->assertGreaterThanOrEqual(1, Payment::where('status', 'failed')->count());
        $this->assertGreaterThanOrEqual(2, Meeting::count());
        $this->assertGreaterThanOrEqual(2, Report::count());
        $this->assertGreaterThanOrEqual(1, Form::has('submissions')->count());
        $this->assertGreaterThanOrEqual(1, EmailCampaign::has('campaignEmails')->count());
        $this->assertGreaterThanOrEqual(2, CampaignEmail::count());
        $this->assertGreaterThanOrEqual(1, RideRequest::whereNotNull('driver_id')->count());
        $this->assertGreaterThanOrEqual(1, Banner::whereNotNull('created_by')->count());
        $seededYahrzeits = Yahrzeit::query()
            ->where('notes', 'Demo yahrzeit record; linked to the sample family.')
            ->withCount('members')
            ->get();
        $this->assertCount(39, $seededYahrzeits);

        foreach ([
            'Tishrei', 'Cheshvan', 'Kislev', 'Tevet', 'Shevat', 'Adar', 'Adar II', 'Nisan', 'Iyar', 'Sivan', 'Tammuz', 'Av', 'Elul',
        ] as $month) {
            $this->assertSame(3, $seededYahrzeits->where('hebrew_month_of_death', $month)->count());
        }

        $this->assertTrue($seededYahrzeits->every(fn (Yahrzeit $yahrzeit) => $yahrzeit->members_count === 3));
        $this->assertGreaterThanOrEqual(4, MemberRelationship::count());
        $this->assertNotNull(
            Invoice::where('invoice_number', 'INV-000001')->firstOrFail()
                ->items()->whereNotNull('gl_account_id')->first()
        );
    }

    public function test_default_seed_includes_a_demo_seating_chart_mid_sale(): void
    {
        $this->seed();

        $chart = SeatingChart::where('image_path', SeatingSeeder::IMAGE_PATH)->sole();
        Storage::disk('public')->assertExists($chart->image_path);
        $this->assertSame(160, $chart->seats()->count());
        $this->assertSame(3, $chart->sections()->count());
        $this->assertSame(4, $chart->seats()->where('is_accessible', true)->count());

        [$lastYear, $upcoming] = SeatingSeason::orderBy('first_service_date')->get()->all();
        $this->assertTrue($lastYear->first_service_date->isPast());
        $this->assertTrue($upcoming->first_service_date->isFuture());
        $this->assertTrue($upcoming->isOpenForMembers());
        $this->assertTrue($upcoming->isRenewalWindowOpen());

        $this->assertGreaterThanOrEqual(80, $lastYear->assignments()->where('status', SeatAssignment::STATUS_RESERVED)->count());
        $lastYearInvoices = $lastYear->invoices();
        $this->assertGreaterThan(0, (clone $lastYearInvoices)->where('status', 'paid')->count());
        $this->assertGreaterThan(0, (clone $lastYearInvoices)->where('status', 'open')->count());
        $this->assertSame(1, (clone $lastYearInvoices)->where('status', 'partial')->count());

        // Renewals in progress: confirmed, still pending, and newcomers buying at non-member prices.
        $this->assertGreaterThan(10, $upcoming->assignments()->where('status', SeatAssignment::STATUS_RESERVED)->count());
        $this->assertGreaterThan(1, $upcoming->assignments()->where('status', SeatAssignment::STATUS_RENEWAL)->count());
        $this->assertGreaterThan(0, $upcoming->assignments()->where('pricing', SeatAssignment::PRICING_NONMEMBER)->count());
        $this->assertGreaterThan(0, $upcoming->invoices()->where('status', 'paid')->count());

        // The member portal demo account sees its seats held for renewal.
        $portalMember = Member::where('email', SeatingSeeder::PORTAL_MEMBER_EMAIL)->sole();
        $this->assertSame(3, $upcoming->assignments()->where('member_id', $portalMember->id)->where('status', SeatAssignment::STATUS_RENEWAL)->count());
    }

    public function test_seating_seed_runs_standalone_and_is_idempotent(): void
    {
        $this->seed(SeatingSeeder::class);
        $this->seed(SeatingSeeder::class);

        $this->assertSame(1, SeatingChart::count());
        $this->assertSame(2, SeatingSeason::count());
        $this->assertGreaterThan(0, SeatAssignment::count());
    }

    #[DataProvider('featureSeeders')]
    public function test_feature_seeders_run_standalone_and_are_idempotent(string $seeder): void
    {
        $this->seed($seeder);
        $first = $this->rowCounts();
        $this->seed($seeder);

        $this->assertSame($first, $this->rowCounts());
        Mail::assertNothingOutgoing();
    }

    public static function featureSeeders(): array
    {
        return collect(self::FEATURE_SEEDERS)->mapWithKeys(fn (string $seeder) => [class_basename($seeder) => [$seeder]])->all();
    }

    /** The seeders depend on today's date: Purim, month ends, Shabbat and leap days all move. */
    #[DataProvider('seedDates')]
    public function test_default_seed_works_on_any_date(string $date): void
    {
        $this->travelTo($date);
        $this->seed();

        $this->assertTrue(BasketCampaign::whereNull('closed_at')->sole()->takesOrders());
        $this->assertSame(2, GLBatch::count());

        // Not every week has a yahrzeit.
        $panels = array_column(app(LobbyDisplay::class)->content()['slides'], 'panel');
        $this->assertSame([], array_values(array_diff(DisplayPolicy::ALL_PANELS, $panels, ['yahrzeits'])));
    }

    public function test_lobby_display_seed_leaves_the_offices_choices_alone(): void
    {
        $this->seed(LobbyDisplaySeeder::class);
        $token = DisplayPolicy::token();
        $this->get('/tv/'.$token)->assertOk();

        DisplayPolicy::save(false, 'side', ['events'], 30, 'he');
        $this->seed(LobbyDisplaySeeder::class);

        $this->assertFalse(DisplayPolicy::enabled());
        $this->assertSame(['side', ['events'], 30, 'he', $token], [DisplayPolicy::layout(), DisplayPolicy::panels(), DisplayPolicy::seconds(), DisplayPolicy::locale(), DisplayPolicy::token()]);
    }

    public static function seedDates(): array
    {
        return [
            'New Year' => ['2027-01-01 02:00:00'],
            'Purim' => ['2027-03-23 15:00:00'],
            'end of a month' => ['2027-05-31 23:30:00'],
            'Shabbat' => ['2027-10-02 16:00:00'],
            'leap day' => ['2028-02-29 12:00:00'],
        ];
    }

    public function test_default_seed_shows_each_feature_in_use_without_sending_anything(): void
    {
        $this->seed();

        // Calendar and ritual
        $this->assertSame(3, WorshipService::has('events')->count());
        $this->assertSame(3, EventSeries::has('events')->count());
        $this->assertSame(1, Event::whereNotNull('series_id')->where('is_exception', true)->count());
        $this->assertSame(1, Calendar::whereNotNull('board_id')->has('events')->count());
        $this->assertGreaterThan(0, app(HonorHistory::class)->waiting(6)->whereNull('last')->count());
        $this->assertSame(2, app(YahrzeitReview::class)->pending()->count());

        // Community
        $this->assertTrue(DirectoryPolicy::enabled());
        $this->assertSame(5, app(Consents::class)->active()->count());
        $this->assertSame(2, Form::signUpSheets()->has('claims')->count());
        $this->assertNotNull(Form::signUpSheets()->whereNotNull('note_id')->first());
        foreach ([Booking::PENDING, Booking::APPROVED, Booking::DECLINED, Booking::CANCELLED] as $status) {
            $this->assertGreaterThan(0, Booking::where('status', $status)->count(), $status);
        }
        $this->assertSame(3, HtmlAsset::has('albumPhoto')->where('is_private', false)->count());
        $this->assertSame(2, HtmlAsset::has('albumPhoto')->where('is_private', true)->count());
        $this->assertSame(1, BasketCampaign::whereNotNull('closed_at')->count());

        // Money
        $this->assertTrue(FundraisingCampaign::where('is_public', true)->sole()->isAcceptingGifts());
        $this->assertGreaterThan(0, Pledge::where('status', 'fulfilled')->count());
        $this->assertSame(1, Payment::whereNotNull('refund_of_id')->where('status', Payment::STATUS_COMPLETED)->count());
        $this->assertSame(1, Payment::where('payment_method', Payment::METHOD_ACH)->where('status', Payment::STATUS_REVERSED)->count());
        foreach ([AutopayCharge::PAID, AutopayCharge::RETRYING, AutopayCharge::FAILED] as $status) {
            $this->assertSame(1, AutopayCharge::where('status', $status)->count(), $status);
        }
        $this->assertSame(1, GLBatch::whereNotNull('posted_at')->count());
        $this->assertSame(1, GLBatch::whereNull('posted_at')->count());

        // Nothing waiting to go out, now or when the scheduler next runs.
        Mail::assertNothingOutgoing();
        $this->assertSame(0, SmsMessage::where('status', SmsMessage::QUEUED)->count());
        $this->assertSame(0, StatementSend::where('status', StatementSend::QUEUED)->count());
        $this->assertFalse(SmsSettings::ready());
        $this->assertFalse(SchedulePolicy::emailEnabled());
        $this->assertFalse(InvoiceReminderPolicy::enabled());
        $this->assertFalse(YahrzeitReminderPolicy::enabled());
    }

    /** @return array<string, int> */
    private function rowCounts(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }
}
