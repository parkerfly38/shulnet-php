<?php

namespace App\Services\Migration\Importers;

use App\Models\Yahrzeit;
use App\Services\HebrewCalendarService;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;

/**
 * Yahrzeits, linked to the member who observes them. A source that lists one row per mourner can repeat
 * the same yahrzeit ID: the yahrzeit is created once and each mourner is linked to it.
 */
class YahrzeitsImporter implements EntityImporter
{
    public function __construct(private readonly HebrewCalendarService $calendar) {}

    public function key(): string
    {
        return 'yahrzeits';
    }

    public function label(): string
    {
        return 'Yahrzeits';
    }

    public function description(): string
    {
        return 'Import after people. Needs a Gregorian date of death, or a Hebrew day and month.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Yahrzeit ID', 'required' => true],
            'person_id' => ['label' => 'Mourner person ID'],
            'account_id' => ['label' => 'Mourner account ID'],
            'relationship' => ['label' => 'Relationship to mourner'],
            'name' => ['label' => 'Name of deceased', 'required' => true],
            'hebrew_name' => ['label' => 'Hebrew name of deceased'],
            'date_of_death' => ['label' => 'Date of death'],
            'hebrew_day_of_death' => ['label' => 'Hebrew day of death'],
            'hebrew_month_of_death' => ['label' => 'Hebrew month of death'],
            'hebrew_year_of_death' => ['label' => 'Hebrew year of death'],
            'notes' => ['label' => 'Notes'],
        ];
    }

    public function valueMaps(): array
    {
        return [];
    }

    public function import(array $row, ImportContext $context): string
    {
        $sourceId = ImportContext::sourceId($row);
        $mourner = $context->member($row, required: false);
        $name = Values::text($row['name'] ?? null) ?? throw new RowException('The name of the deceased is required.');

        $attributes = ['name' => $name, 'hebrew_name' => Values::text($row['hebrew_name'] ?? null), 'notes' => Values::text($row['notes'] ?? null)]
            + $this->dates($row);

        $yahrzeit = $context->find('yahrzeits', $sourceId);
        $outcome = $yahrzeit ? self::UPDATED : self::CREATED;

        if ($yahrzeit) {
            $yahrzeit->fill(array_filter($attributes, fn ($v) => $v !== null))->save();
        } else {
            $yahrzeit = Yahrzeit::create($attributes + ['observance_type' => 'standard']);
            $context->remember('yahrzeits', $sourceId, $yahrzeit);
        }

        if ($mourner) {
            $yahrzeit->members()->syncWithoutDetaching([
                $mourner->id => ['relationship' => Values::text($row['relationship'] ?? null)],
            ]);
        }

        return $outcome;
    }

    /** @return array{date_of_death: ?string, hebrew_day_of_death: ?int, hebrew_month_of_death: ?string, hebrew_year_of_death: ?int} */
    private function dates(array $row): array
    {
        $gregorian = Values::date($row['date_of_death'] ?? null);
        $day = Values::text($row['hebrew_day_of_death'] ?? null);
        $monthRaw = Values::text($row['hebrew_month_of_death'] ?? null);
        $year = Values::text($row['hebrew_year_of_death'] ?? null);
        $year = $year !== null ? (int) $year : null;

        $month = null;
        if ($monthRaw !== null) {
            $month = is_numeric($monthRaw) ? (int) $monthRaw : $this->calendar->getMonthNumberFromName($monthRaw, $year);
            if ($month === null) {
                throw new RowException("\"{$monthRaw}\" is not a Hebrew month.");
            }
        }

        if ($gregorian !== null && ($day === null || $month === null)) {
            $hebrew = $this->calendar->gregorianToHebrew($gregorian);
            [$day, $month, $year] = [$hebrew['day'], $hebrew['month'], $year ?? $hebrew['year']];
        } elseif ($gregorian === null && $day !== null && $month !== null && $year !== null) {
            $converted = $this->calendar->hebrewToGregorian((int) $day, $month, $year);
            $gregorian = $converted ? Values::date($converted) : null;
        }

        if ($gregorian === null && ($day === null || $month === null)) {
            throw new RowException('A date of death, or a Hebrew day and month of death, is required.');
        }

        // Store the month by name, as the yahrzeit screens do ("Nisan", "Adar II"); the monthly list
        // looks yahrzeits up by name. A known date of death gives the exact name for its year;
        // otherwise the name as written, keeping Adar I and Adar II apart even with no year.
        $monthName = $gregorian !== null
            ? $this->calendar->gregorianToHebrew($gregorian)['month']
            : ($monthRaw !== null ? $this->calendar->canonicalMonthName($monthRaw, $year) : null);

        return [
            'date_of_death' => $gregorian,
            'hebrew_day_of_death' => $day !== null ? (int) $day : null,
            'hebrew_month_of_death' => $monthName,
            'hebrew_year_of_death' => $year,
        ];
    }
}
