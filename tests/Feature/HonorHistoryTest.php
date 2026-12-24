<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\GabbaiAssignment;
use App\Models\Member;
use App\Models\Setting;
use App\Models\User;
use App\Services\HonorHistory\HonorTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Who has had honors and who has gone without (issue #98). Today is December 24, 2026, in New York. */
class HonorHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-24 17:00:00');
        Setting::set('site_timezone', 'America/New_York');
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Gabbai]]));
    }

    public function test_the_report_counts_each_members_honors_in_the_dates(): void
    {
        $avi = $this->person('Avi');
        $ben = $this->person('Ben');
        $this->honor($avi, '2026-03-07', '3', 'Ki Tisa');
        $this->honor($avi, '2026-05-02', 'M');
        $this->honor($avi, '2026-08-01', '1');
        $this->honor($ben, '2026-03-07', '4');
        $this->honor($ben, '2026-02-28', '4');
        $this->honor(null, '2026-03-07', '5');

        $rows = $this->rows(['from' => '2026-03-01', 'to' => '2026-05-02']);

        $this->assertSame(['Avi Levi', 'Ben Levi'], array_column($rows, 'name'));
        $this->assertSame([2, 1], array_column($rows, 'count'));
        $this->assertSame(['2026-08-01', '2026-03-07'], array_column($rows, 'last'));
        $this->assertSame([
            ['date' => '2026-05-02', 'honor' => 'Maftir', 'portion' => null],
            ['date' => '2026-03-07', 'honor' => 'Aliyah 3 (Shlishi)', 'portion' => 'Ki Tisa'],
        ], $rows[0]['honors']);
    }

    public function test_the_report_filters_by_honor_and_member(): void
    {
        $avi = $this->person('Avi');
        $ben = $this->person('Ben');
        $this->honor($avi, '2026-06-06', '3');
        $this->honor($avi, '2026-10-10', 'Opening Ark');
        $this->honor($ben, '2026-06-13', 'Aliyah 3');
        $this->honor($ben, '2026-06-20', 'Maftir');

        $this->assertSame([['Avi Levi', 1, '2026-06-06'], ['Ben Levi', 1, '2026-06-13']], $this->summary(['honor' => '3']));
        $this->assertSame([['Avi Levi', 1, '2026-10-10']], $this->summary(['honor' => 'opening ark']));
        $this->assertSame([['Ben Levi', 2, '2026-06-20'], ['Avi Levi', 1, '2026-06-06']], $this->summary(['honor' => 'aliyot']));
        $this->assertSame([['Ben Levi', 2, '2026-06-20']], $this->summary(['member_id' => $ben->id]));
        $this->assertSame([], $this->summary(['member_id' => $ben->id, 'honor' => 'opening ark']));

        $this->page([])->assertInertia(fn (Assert $page) => $page->where('types', [
            ['key' => '3', 'name' => 'Aliyah 3 (Shlishi)'], ['key' => 'M', 'name' => 'Maftir'], ['key' => 'opening ark', 'name' => 'Opening Ark'],
        ]));
    }

    public function test_an_honor_counts_from_its_own_day_and_only_once(): void
    {
        $avi = $this->person('Avi');
        $this->honor($avi, '2026-12-24', '3');
        $this->honor($avi, '2026-12-24', 'Aliyah 3');
        $this->honor($avi, '2026-12-25', '4');

        $this->assertSame([['Avi Levi', 1, '2026-12-24']], $this->summary(['from' => '2026-12-01', 'to' => '2026-12-31']));

        // Already the 25th in UTC, but not at the synagogue
        $this->travelTo('2026-12-25 02:00:00');
        $this->assertSame([['Avi Levi', 1, '2026-12-24']], $this->summary(['from' => '2026-12-01', 'to' => '2026-12-31']));
    }

    public function test_not_honored_lists_never_honored_first_and_then_the_longest_wait(): void
    {
        $this->honor($this->person('Recent'), '2026-06-25', '3');
        $this->honor($this->person('Edge'), '2026-06-24', '3');
        $this->honor($this->person('Old'), '2020-01-04', '3');
        $soon = $this->person('Soon');
        $this->honor($soon, '2027-01-09', '3');
        $this->honor($soon, '2027-01-02', '6');
        $this->person('Never');

        $this->assertSame([
            ['Never Levi', null, null],
            ['Soon Levi', null, '2027-01-02'],
            ['Old Levi', '2020-01-04', null],
            ['Edge Levi', '2026-06-24', null],
        ], $this->waiting());
        $this->assertSame(['Never Levi', 'Soon Levi', 'Old Levi'], array_column($this->waiting(['months' => 12]), 0));
        $this->assertSame([['Soon Levi', null, '2027-01-09']], $this->waiting(['honor' => '3', 'member_id' => $soon->id]));
    }

    public function test_not_honored_looks_at_the_chosen_kind_of_honor(): void
    {
        $this->honor($this->person('Avi'), '2026-12-19', 'Opening Ark');

        $this->assertSame([], $this->waiting());
        $this->assertSame([['Avi Levi', null, null]], $this->waiting(['honor' => 'aliyot']));
    }

    public function test_not_honored_leaves_out_people_who_would_not_be_called(): void
    {
        $this->person('Former', ['member_type' => 'former']);
        $this->person('Prospect', ['member_type' => 'prospect']);
        $this->person('Contact', ['member_type' => 'contact']);
        $this->person('Deceased', ['deceased' => true]);
        $this->person('Twelve', ['dob' => '2013-12-25']);
        $this->person('Thirteen', ['dob' => '2013-12-24']);

        $this->assertSame(['Thirteen Levi'], array_column($this->waiting(), 0));
    }

    public static function spellings(): array
    {
        return [
            ['3', '3'], ['Aliyah 3', '3'], ['aliya 3', '3'], ['Aliyah 3 (Shlishi)', '3'], ['Shlishi', '3'], ["Revi'i", '4'], ['Revi’i', '4'],
            ['Kohen', '1'], ['Levi', '2'], ['M', 'M'], ['maftir', 'M'], ['10', '10'], ['Opening Ark ', 'opening ark'], ['Ark 2', 'ark 2'], ['פתיחת הארון', 'פתיחת הארון'],
        ];
    }

    #[DataProvider('spellings')]
    public function test_spellings_of_an_honor_are_one_kind(string $honor, string $key): void
    {
        $this->assertSame($key, HonorTypes::key($honor));
    }

    public function test_the_excel_files_match_the_filters(): void
    {
        $avi = $this->person('Avi');
        $this->honor($avi, '2026-03-07', '3', 'Ki Tisa');
        $this->honor($avi, '2026-05-02', 'M');
        $this->honor($this->person('=1+1'), '2026-05-02', '4');
        $this->person('Never');

        $received = $this->workbook(['from' => '2026-01-01', 'to' => '2026-12-01']);
        $this->assertSame([['Member', 'Honors received', 'Last honor'], ['Avi Levi', 2, '2026-05-02'], ['=1+1 Levi', 1, '2026-05-02']], $received[0]);
        $this->assertCount(4, $received[1]);
        $this->assertContains(['2026-03-07', 'Avi Levi', 'Aliyah 3 (Shlishi)', 'Ki Tisa'], $received[1]);
        $this->assertCount(2, $this->workbook(['from' => '2026-01-01', 'to' => '2026-12-01', 'honor' => 'M'])[0]);

        $waiting = $this->workbook(['view' => 'waiting', 'months' => 12]);
        $this->assertSame([['Member', 'Last honor', 'Next honor'], ['Never Levi', 'Never', null]], $waiting[0]);
    }

    public function test_bad_filters_are_refused_and_missing_ones_have_defaults(): void
    {
        $this->page([])->assertInertia(fn (Assert $page) => $page->component('admin/gabbai/history')
            ->where('filters', ['view' => 'received', 'from' => '2025-12-24', 'to' => '2026-12-24', 'months' => 6, 'honor' => null, 'member_id' => null]));

        $this->get('/admin/gabbai/history?from=2026-05-02&to=2026-05-01')->assertSessionHasErrors('to');
        $this->get('/admin/gabbai/history?to=2020-01-01')->assertSessionHasErrors('to');
        $this->get('/admin/gabbai/history?view=waiting&months=0')->assertSessionHasErrors('months');
        $this->get('/admin/gabbai/history?member_id=999')->assertSessionHasErrors('member_id');
    }

    public function test_it_needs_the_gabbai_permission(): void
    {
        $this->actingAs(User::factory()->create(['roles' => [UserRole::Member]]));

        $this->get('/admin/gabbai/history')->assertForbidden();
        $this->get('/admin/gabbai/history/export')->assertForbidden();
    }

    private function person(string $first, array $attributes = []): Member
    {
        return Member::factory()->create($attributes + ['first_name' => $first, 'last_name' => 'Levi', 'member_type' => 'member', 'dob' => null]);
    }

    private function honor(?Member $member, string $date, string $honor, ?string $portion = null): void
    {
        GabbaiAssignment::create(['member_id' => $member?->id, 'date' => $date, 'honor' => $honor, 'portion' => $portion]);
    }

    private function page(array $query): TestResponse
    {
        return $this->get('/admin/gabbai/history?'.http_build_query($query))->assertOk();
    }

    private function rows(array $query): array
    {
        return $this->page($query)->viewData('page')['props']['rows'];
    }

    /** @return list<array{string, int, string}> name, count and last date */
    private function summary(array $query): array
    {
        return array_map(fn (array $row) => [$row['name'], $row['count'], $row['last']], $this->rows($query));
    }

    /** @return list<array{string, ?string, ?string}> name, last and next date */
    private function waiting(array $query = []): array
    {
        return array_map(fn (array $row) => [$row['name'], $row['last'], $row['next']], $this->rows($query + ['view' => 'waiting']));
    }

    /** @return list<list<list<mixed>>> each sheet's rows */
    private function workbook(array $query): array
    {
        $file = $this->get('/admin/gabbai/history/export?'.http_build_query($query))->assertOk()->assertDownload()->baseResponse->getFile();

        return array_map(fn ($sheet) => $sheet->toArray(formatData: false), IOFactory::load($file->getPathname())->getAllSheets());
    }
}
