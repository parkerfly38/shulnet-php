<?php

namespace Tests\Feature;

use App\Imports\YahrzeitsImport;
use App\Models\Yahrzeit;
use App\Services\HebrewCalendarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Yahrzeits → Import: months are stored by standard name, as the yahrzeit screens store them. */
class YahrzeitSpreadsheetImportTest extends TestCase
{
    use RefreshDatabase;

    private function import(array $row): ?Yahrzeit
    {
        $yahrzeit = (new YahrzeitsImport(app(HebrewCalendarService::class)))->model($row + ['name' => 'Abraham Levi']);
        $yahrzeit?->save();

        return $yahrzeit;
    }

    public function test_spellings_are_stored_as_the_standard_name(): void
    {
        foreach (['Nissan' => 'Nisan', 'iyyar' => 'Iyar', 'Teves' => 'Tevet', 'Adar Sheni' => 'Adar II', 'Adar Rishon' => 'Adar I', 'Adar' => 'Adar'] as $written => $stored) {
            $yahrzeit = $this->import(['name' => "Row $written", 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => $written]);
            $this->assertSame($stored, $yahrzeit->hebrew_month_of_death, $written);
        }
    }

    public function test_a_month_number_is_stored_by_name_for_its_year(): void
    {
        $this->assertSame('Adar II', $this->import(['name' => 'A', 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => 7, 'hebrew_year_of_death' => 5784])->hebrew_month_of_death);
        $this->assertSame('Adar', $this->import(['name' => 'B', 'hebrew_day_of_death' => 10, 'hebrew_month_of_death' => 7, 'hebrew_year_of_death' => 5786])->hebrew_month_of_death);
    }

    public function test_a_row_with_only_a_date_of_death_stores_its_hebrew_month(): void
    {
        // 10 April 2001 was 17 Nisan 5761.
        $yahrzeit = $this->import(['date_of_death' => '2001-04-10']);

        $this->assertSame(17, (int) $yahrzeit->hebrew_day_of_death);
        $this->assertSame('Nisan', $yahrzeit->hebrew_month_of_death);
    }

    public function test_a_leap_year_hebrew_date_gives_the_right_date_of_death(): void
    {
        // 15 Nisan 5784 was Pesach, 23 April 2024; it used to come out a month late, in Iyar.
        $yahrzeit = $this->import(['hebrew_day_of_death' => 15, 'hebrew_month_of_death' => 'Nisan', 'hebrew_year_of_death' => 5784]);

        $this->assertSame('2024-04-23', $yahrzeit->date_of_death->toDateString());
    }

    public function test_importing_the_same_hebrew_date_again_updates_rather_than_duplicates(): void
    {
        $this->import(['hebrew_day_of_death' => 3, 'hebrew_month_of_death' => 'Nissan']);
        $this->assertNull($this->import(['hebrew_day_of_death' => 3, 'hebrew_month_of_death' => 'Nisan', 'notes' => 'Second file']));

        $this->assertSame(1, Yahrzeit::where('name', 'Abraham Levi')->count());
        $this->assertSame('Second file', Yahrzeit::where('name', 'Abraham Levi')->value('notes'));
    }
}
