<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\FundraisingCampaign;
use App\Models\GabbaiAssignment;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MemberRelationship;
use App\Models\MigrationImport;
use App\Models\Payment;
use App\Models\Pledge;
use App\Models\SeatAssignment;
use App\Models\SeatingChart;
use App\Models\SeatingSeason;
use App\Models\User;
use App\Models\Yahrzeit;
use App\Services\Fundraising\CampaignReportService;
use App\Services\Migration\Values;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DataMigrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeStorage('local');
        $this->admin = User::factory()->create(['roles' => ['admin']]);
    }

    private const PEOPLE = <<<'CSV'
        Person ID,Household ID,Relation,Type,First,Last,Email,Phone,Birth Date
        P1,A1,Head,Member,Sarah,Levi,sarah@example.com,555-0100,03/15/1970
        P2,A1,Spouse,Member,David,Levi,,,
        P3,A1,Son,Member,Noah,Levi,,,2010-06-01
        P4,A2,Head,Prospect,Ruth,Cohen,ruth@example.com,,
        CSV;

    /** Upload a CSV and return the import, with the suggested column mapping. */
    private function upload(string $entity, string $csv, string $name = 'export.csv'): MigrationImport
    {
        $csv = implode("\n", array_map('trim', explode("\n", trim($csv))));

        $this->actingAs($this->admin)
            ->post('/admin/data-migration', [
                'source' => 'generic',
                'entity' => $entity,
                'file' => UploadedFile::fake()->createWithContent($name, $csv),
            ])
            ->assertRedirect();

        return MigrationImport::latest('id')->firstOrFail();
    }

    private function map(MigrationImport $import, array $columnMap = [], array $valueMaps = []): void
    {
        $this->actingAs($this->admin)
            ->put("/admin/data-migration/{$import->id}/mapping", [
                'column_map' => $columnMap + ($import->column_map ?? []),
                'value_maps' => array_replace_recursive($import->value_maps ?? [], $valueMaps),
            ])
            ->assertSessionHasNoErrors();
    }

    private function dryRun(MigrationImport $import): array
    {
        $this->actingAs($this->admin)->post("/admin/data-migration/{$import->id}/dry-run")->assertRedirect();

        return $import->fresh()->dry_run_summary;
    }

    private function commit(MigrationImport $import): array
    {
        $this->dryRun($import);
        $this->actingAs($this->admin)->post("/admin/data-migration/{$import->id}/commit")->assertRedirect();

        return $import->fresh()->commit_summary;
    }

    private function importPeople(): void
    {
        $this->commit($this->upload('people', self::PEOPLE));
    }

    public function test_only_staff_with_settings_permission_can_use_it(): void
    {
        $this->actingAs(User::factory()->create(['roles' => ['member']]))
            ->get('/admin/data-migration')
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get('/admin/data-migration')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/data-migration/index')
                ->has('sources', 1)
                ->has('entities', 7));
    }

    public function test_upload_suggests_column_and_value_mappings(): void
    {
        $import = $this->upload('people', self::PEOPLE);

        $this->assertSame(4, $import->row_count);
        $this->assertSame('Person ID', $import->column_map['source_id']);
        $this->assertSame('Household ID', $import->column_map['account_id']);
        $this->assertSame('First', $import->column_map['first_name']);
        $this->assertSame('Birth Date', $import->column_map['dob']);
        $this->assertSame('member', $import->value_maps['member_type']['Member']);
        $this->assertSame('head', $import->value_maps['relationship']['Head']);
        $this->assertSame('spouse', $import->value_maps['relationship']['Spouse']);

        $this->actingAs($this->admin)
            ->get("/admin/data-migration/{$import->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/data-migration/show')
                ->has('sample_rows', 4)
                ->has('value_maps', 2));
    }

    public function test_mapping_requires_every_required_field(): void
    {
        $import = $this->upload('people', self::PEOPLE);

        $this->actingAs($this->admin)
            ->put("/admin/data-migration/{$import->id}/mapping", ['column_map' => ['source_id' => 'Person ID']])
            ->assertSessionHasErrors('column_map');
    }

    public function test_commit_requires_a_dry_run_first(): void
    {
        $import = $this->upload('people', self::PEOPLE);

        $this->actingAs($this->admin)->post("/admin/data-migration/{$import->id}/commit")->assertSessionHas('error');
        $this->assertSame(0, Member::count());
    }

    public function test_dry_run_reports_counts_errors_and_unmapped_values_without_writing(): void
    {
        $import = $this->upload('people', self::PEOPLE."\nP5,A3,Head,Lapsed,,Nameless,,,\nP6,A3,Daughter,Member,Ada,Bad,not-an-email,,");

        $summary = $this->dryRun($import);

        $this->assertSame(6, $summary['rows']);
        $this->assertSame(4, $summary['created']);
        $this->assertSame(2, $summary['failed']);
        $this->assertSame(['First and last name are required.', '"not-an-email" is not an email address.'], array_column($summary['errors'], 'message'));
        $this->assertSame([6, 7], array_column($summary['errors'], 'line'));
        $this->assertSame(['Lapsed'], $summary['unmapped']['member_type']);

        $this->assertSame(0, Member::count());
        $this->assertDatabaseCount('migration_records', 0);
        $this->assertSame(MigrationImport::STATUS_DRY_RUN, $import->fresh()->status);
    }

    public function test_people_import_links_households_and_is_idempotent(): void
    {
        Member::factory()->create(['email' => 'ruth@example.com', 'first_name' => 'Ruth', 'last_name' => 'Old', 'phone1' => '555-9999']);

        $summary = $this->commit($this->upload('people', self::PEOPLE));

        $this->assertEquals(['created' => 3, 'updated' => 1, 'failed' => 0], array_intersect_key($summary, array_flip(['created', 'updated', 'failed'])));
        $this->assertSame(4, Member::count());

        $sarah = Member::where('email', 'sarah@example.com')->firstOrFail();
        $this->assertSame('1970-03-15', $sarah->dob->toDateString());
        $this->assertEqualsCanonicalizing(['spouse', 'son'], MemberRelationship::where('member_id', $sarah->id)->pluck('relationship_type')->all());

        // The existing Ruth was matched by email: updated, not duplicated, and nothing blanked.
        $ruth = Member::where('email', 'ruth@example.com')->sole();
        $this->assertSame('Cohen', $ruth->last_name);
        $this->assertSame('555-9999', $ruth->phone1);
        $this->assertSame('prospect', $ruth->member_type);

        // Running the same file again updates the same people.
        $again = $this->commit($this->upload('people', self::PEOPLE));
        $this->assertSame(0, $again['created']);
        $this->assertSame(4, $again['updated']);
        $this->assertSame(4, Member::count());
        $this->assertSame(2, MemberRelationship::count());
    }

    public function test_financial_history_imports_with_balances_that_match_the_source(): void
    {
        $this->importPeople();
        $dues = ChartOfAccount::create(['account_code' => '4000', 'account_name' => 'Membership Dues', 'account_type' => 'revenue']);
        $school = ChartOfAccount::create(['account_code' => '4100', 'account_name' => 'Religious School', 'account_type' => 'revenue']);
        $appeal = FundraisingCampaign::create(['name' => 'Kol Nidre Appeal', 'slug' => 'kol-nidre', 'status' => 'active']);
        $building = FundraisingCampaign::create(['name' => 'Building Fund', 'slug' => 'building', 'status' => 'active']);

        // Source balances: A1 owes 1800 + 600 - 1000 - 600 = 800; A2 owes 300 - 300 = 0.
        $charges = $this->upload('charges', <<<'CSV'
            Charge ID,Household ID,Charge Date,Type,Description,Amount
            C1,A1,2025-07-01,DUES,Dues 5786,"$1,800.00"
            C2,A1,2025-09-01,SCHOOL,Religious school,600
            C3,A2,2025-07-01,Dues,Dues 5786,300.00
            C4,A2,2025-08-01,KIDDUSH,Kiddush sponsorship,0
            CSV);
        $this->map($charges, valueMaps: ['charge_type' => ['DUES' => (string) $dues->id, 'SCHOOL' => (string) $school->id]]);
        $chargeSummary = $this->commit($charges);
        $this->assertSame(3, $chargeSummary['created']);
        $this->assertStringContainsString('more than zero', $chargeSummary['errors'][0]['message']);
        $this->assertSame(['Dues'], $chargeSummary['unmapped']['charge_type']);

        $pledges = $this->upload('pledges', <<<'CSV'
            Pledge ID,Household ID,Fund,Pledge Amount,Pledge Date
            G1,A1,Kol Nidre Appeal,500,2025-10-01
            G2,A2,Unknown Fund,100,2025-10-01
            CSV);
        $pledgeSummary = $this->commit($pledges);
        $this->assertSame(1, $pledgeSummary['created']);
        $this->assertStringContainsString('Unknown Fund', $pledgeSummary['errors'][0]['message']);

        $payments = $this->upload('payments', <<<'CSV'
            Payment ID,Household ID,Payment Date,Amount,Payment Method,Check Number,Applied To,Pledge,Fund
            T1,A1,2025-07-15,1000,Check,1234,,,
            T2,A1,2025-09-15,600,Credit Card,,C2,,
            T3,A1,2025-10-15,500,Check,1250,,G1,
            T4,A1,2025-11-01,180,Cash,,,,Building Fund
            T5,A2,2025-07-10,300,Cash,,,,
            T6,A2,2025-12-01,50,Cash,,,,
            CSV);
        $this->assertSame('credit_card', $payments->value_maps['method']['Credit Card']);
        $this->map($payments, valueMaps: ['campaign' => ['Building Fund' => (string) $building->id]]);
        $paymentSummary = $this->commit($payments);

        $this->assertSame(5, $paymentSummary['created']);
        $this->assertSame(1, $paymentSummary['failed']);
        $this->assertSame('T6', $paymentSummary['errors'][0]['source_id']);
        $this->assertStringContainsString('more than the open balance of 0', $paymentSummary['errors'][0]['message']);

        $sarah = Member::where('email', 'sarah@example.com')->firstOrFail();
        $ruth = Member::where('email', 'ruth@example.com')->firstOrFail();
        $this->assertEquals(800.0, Invoice::where('member_id', $sarah->id)->get()->sum->balance);
        $this->assertEquals(0.0, Invoice::where('member_id', $ruth->id)->get()->sum->balance);

        // The first payment went to the oldest charge; the dues invoice is half paid and on the right GL account.
        $duesInvoice = Invoice::where('member_id', $sarah->id)->whereHas('items', fn ($q) => $q->where('gl_account_id', $dues->id))->firstOrFail();
        $this->assertSame('partial', $duesInvoice->status);
        $this->assertEquals(1000, $duesInvoice->amount_paid);
        $this->assertSame('2025-07-01', $duesInvoice->invoice_date->toDateString());
        $this->assertSame('1234', Payment::where('invoice_id', $duesInvoice->id)->value('transaction_id'));

        // The pledge is paid and shows in the campaign's reports; so does the donation.
        $pledge = Pledge::sole();
        $this->assertSame('fulfilled', $pledge->status);
        $this->assertSame('2025-10-01', $pledge->pledged_on->toDateString());
        $reports = app(CampaignReportService::class);
        $this->assertEquals(500, $reports->summary($appeal)['raised']);
        $this->assertEquals(180, $reports->summary($building)['raised']);
        $this->assertSame($sarah->id, Gift::where('campaign_id', $building->id)->value('member_id'));

        // Re-running every file creates nothing new.
        $this->assertSame(3, $this->commit($this->upload('charges', "Charge ID,Household ID,Charge Date,Amount\nC1,A1,2025-07-01,1800\nC2,A1,2025-09-01,600\nC3,A2,2025-07-01,300"))['skipped']);
        $rerun = $this->commit(MigrationImport::findOrFail($payments->id));
        $this->assertSame(5, $rerun['skipped']);
        $this->assertSame(4, Invoice::count()); // three charges and the pledge's invoice
        $this->assertEquals(800.0, Invoice::where('member_id', $sarah->id)->get()->sum->balance);
        $this->assertSame(2, Gift::count());
    }

    public function test_member_page_shows_imported_invoices_and_pledges(): void
    {
        $this->importPeople();
        $appeal = FundraisingCampaign::create(['name' => 'Kol Nidre Appeal', 'slug' => 'kol-nidre', 'status' => 'active']);
        $this->commit($this->upload('charges', "Charge ID,Household ID,Charge Date,Description,Amount\nC1,A1,2025-07-01,Dues 5786,1800"));
        $this->commit($this->upload('pledges', "Pledge ID,Household ID,Fund,Pledge Amount,Pledge Date\nG1,A1,Kol Nidre Appeal,500,2025-10-01"));
        $this->commit($this->upload('payments', "Payment ID,Household ID,Payment Date,Amount,Pledge\nT1,A1,2025-10-15,200,G1"));

        $sarah = Member::where('email', 'sarah@example.com')->firstOrFail();

        $this->actingAs($this->admin)
            ->get("/admin/members/{$sarah->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->has('financialHistory.invoices', 2)
                ->has('financialHistory.pledges', 1)
                ->where('financialHistory.pledges.0.campaign', 'Kol Nidre Appeal')
                ->where('financialHistory.pledges.0.paid', 200)
                ->where('financialHistory.pledges.0.balance', 300));
    }

    public function test_yahrzeits_seats_and_honors_import(): void
    {
        $this->importPeople();

        $yahrzeits = $this->commit($this->upload('yahrzeits', <<<'CSV'
            Yahrzeit ID,Mourner ID,Relationship,Deceased Name,Date of Death,Hebrew Day,Hebrew Month
            Y1,P1,Father,Abraham Levi,2001-04-10,,
            Y1,P2,Father-in-law,Abraham Levi,2001-04-10,,
            Y2,P4,Mother,Miriam Cohen,,15,Shevat
            Y3,P4,Mother,No Date,,,
            CSV));
        $this->assertEquals(['created' => 2, 'updated' => 1, 'failed' => 1], array_intersect_key($yahrzeits, array_flip(['created', 'updated', 'failed'])));
        $abraham = Yahrzeit::where('name', 'Abraham Levi')->sole();
        $this->assertCount(2, $abraham->members);
        $this->assertNotNull($abraham->hebrew_day_of_death);
        $this->assertSame('15', (string) Yahrzeit::where('name', 'Miriam Cohen')->value('hebrew_day_of_death'));
        $this->assertSame('Shevat', Yahrzeit::where('name', 'Miriam Cohen')->value('hebrew_month_of_death'));
        // From a date of death: 10 April 2001 was 17 Nisan 5761.
        $this->assertSame('Nisan', $abraham->hebrew_month_of_death);

        $chart = SeatingChart::create(['name' => 'Sanctuary']);
        foreach (['A1', 'A2'] as $i => $label) {
            $chart->seats()->create(['label' => $label, 'x' => $i, 'y' => 1, 'member_price' => 180, 'nonmember_price' => 300]);
        }
        $season = SeatingSeason::create(['seating_chart_id' => $chart->id, 'name' => 'High Holidays 5786']);

        $seats = $this->commit($this->upload('seats', <<<'CSV'
            Assignment ID,Person ID,Season,Seat Number,Occupant
            S1,P1,High Holidays 5786,A1,Sarah Levi
            S2,P2,High Holidays 5786,A1,David Levi
            S3,P2,High Holidays 5786,Z9,
            CSV));
        $this->assertSame(1, $seats['created']);
        $this->assertSame(2, $seats['failed']);
        $assignment = SeatAssignment::sole();
        $this->assertSame($season->id, $assignment->seating_season_id);
        $this->assertEquals(180, $assignment->price);
        $this->assertSame('import', $assignment->source);

        $honors = $this->commit($this->upload('honors', "Honor ID,Person ID,Date,Honor,Parsha\nH1,P1,2025-10-04,Shlishi,Haazinu\nH2,P2,".now()->addWeek()->toDateString().",Maftir,"));
        $this->assertSame(2, $honors['created']);
        $past = GabbaiAssignment::where('honor', 'Shlishi')->sole();
        $this->assertNotNull($past->notified_at);
        $this->assertNull(GabbaiAssignment::where('honor', 'Maftir')->value('notified_at'));
    }

    // A death in a leap year keeps its month: 15 Nisan 5784 is Pesach, April 23, 2024, not a day in Iyar.
    public function test_a_yahrzeit_in_a_leap_year_imports_with_the_right_month(): void
    {
        $this->importPeople();

        $this->commit($this->upload('yahrzeits', <<<'CSV'
            Yahrzeit ID,Mourner ID,Relationship,Deceased Name,Date of Death,Hebrew Day,Hebrew Month,Hebrew Year
            Y1,P1,Father,Abraham Levi,,15,Nisan,5784
            Y2,P2,Mother,Sarah Levi,,10,Adar Sheni,
            CSV));

        // No year or date of death: Adar II is kept, so leap years observe it in Adar II.
        $this->assertSame('Adar II', Yahrzeit::where('name', 'Sarah Levi')->value('hebrew_month_of_death'));

        $yahrzeit = Yahrzeit::where('name', 'Abraham Levi')->sole();
        // Stored by name, as the yahrzeit screens store it, so the monthly list finds it.
        $this->assertSame('Nisan', $yahrzeit->hebrew_month_of_death);
        $this->assertSame('2024-04-23', \Illuminate\Support\Carbon::parse($yahrzeit->date_of_death)->toDateString());
    }

    public function test_values_parse_common_export_formats(): void
    {
        $this->assertSame(1234.5, Values::money('$1,234.50'));
        $this->assertSame(-25.0, Values::money('(25.00)'));
        $this->assertSame('2024-01-15', Values::date('1/15/2024'));
        $this->assertSame('2024-01-15', Values::date(45306));
        $this->assertTrue(Values::bool('Yes'));
    }

    public function test_deleting_an_upload_keeps_imported_records(): void
    {
        $import = $this->upload('people', self::PEOPLE);
        $this->commit($import);
        Storage::disk('local')->assertExists($import->path);

        $this->actingAs($this->admin)->delete("/admin/data-migration/{$import->id}")->assertRedirect('/admin/data-migration');

        Storage::disk('local')->assertMissing($import->path);
        $this->assertSame(4, Member::count());
        $this->assertDatabaseCount('migration_records', 6); // four people, two accounts
    }
}
