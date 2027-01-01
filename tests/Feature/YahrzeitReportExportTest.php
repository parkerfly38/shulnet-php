<?php

namespace Tests\Feature;

use App\Exports\YahrzeitExport;
use App\Models\User;
use App\Models\Yahrzeit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class YahrzeitReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['Chaim', 3, 'Nisan'],
            ['Avraham', 20, 'Nisan'],
            ['Rivka', 10, 'Adar'],
            ['Leah', 12, 'Adar I'],
            ['Sarah', 14, 'Adar II'],
            ['Yosef', 2, 'Tishrei'],
            ['Dina', 9, 'Elul'],
        ] as [$name, $day, $month]) {
            Yahrzeit::create(['name' => $name, 'hebrew_day_of_death' => $day, 'hebrew_month_of_death' => $month]);
        }
    }

    private function names(?string $month): array
    {
        return (new YahrzeitExport($month))->collection()->pluck('name')->all();
    }

    public function test_a_month_chosen_on_the_reports_page_finds_its_yahrzeits(): void
    {
        $this->assertSame(['Chaim', 'Avraham'], $this->names('Nisan'));
        $this->assertSame(['Yosef'], $this->names('Tishrei'));
    }

    public function test_adar_choices_follow_how_each_adar_is_observed(): void
    {
        $this->assertSame(['Rivka', 'Leah', 'Sarah'], $this->names('Adar'));
        // In a leap year plain Adar is observed in Adar I.
        $this->assertSame(['Rivka', 'Leah'], $this->names('Adar I'));
        $this->assertSame(['Sarah'], $this->names('Adar II'));
    }

    public function test_old_numeric_month_values_still_work(): void
    {
        // The page used to send numbers; a regular year's 8 is Nisan, 1 is Tishrei.
        $this->assertSame(['Chaim', 'Avraham'], $this->names('8'));
        $this->assertSame(['Yosef'], $this->names('1'));
    }

    public function test_the_whole_list_is_in_calendar_order_then_by_day(): void
    {
        $this->assertSame(['Yosef', 'Rivka', 'Leah', 'Sarah', 'Chaim', 'Avraham', 'Dina'], $this->names(null));
    }

    public function test_the_reports_page_downloads_the_chosen_month(): void
    {
        Excel::fake();

        $this->actingAs(User::factory()->create(['roles' => ['admin']]))
            ->post('/admin/reports/export/yahrzeit', ['month' => 'Nisan'])
            ->assertOk();

        Excel::assertDownloaded('yahrzeit-'.now()->format('Y-m-d').'.xlsx', function (YahrzeitExport $export) {
            return $export->collection()->pluck('name')->all() === ['Chaim', 'Avraham'];
        });
    }
}
