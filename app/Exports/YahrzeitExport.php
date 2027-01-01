<?php

namespace App\Exports;

use App\Models\Yahrzeit;
use App\Services\HebrewCalendarService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class YahrzeitExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    protected $month;
    protected $search;
    protected $startDate;
    protected $endDate;
    protected $hebrewCalendar;

    /** Calendar order, for sorting; months are stored by name. */
    private const MONTH_ORDER = [
        'Tishrei', 'Cheshvan', 'Kislev', 'Tevet', 'Shevat',
        'Adar', 'Adar I', 'Adar II', 'Nisan', 'Iyar', 'Sivan', 'Tammuz', 'Av', 'Elul',
    ];

    /**
     * Stored month names each report choice covers. Plain Adar and Adar I are observed
     * in Adar I in a leap year; Adar II in Adar II. "Adar" lists all three.
     */
    private const MONTH_FILTERS = [
        'Adar' => ['Adar', 'Adar I', 'Adar II'],
        'Adar I' => ['Adar', 'Adar I'],
        'Adar II' => ['Adar II'],
    ];

    public function __construct($month = null, $search = null, $startDate = null, $endDate = null)
    {
        $this->month = $month;
        $this->search = $search;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->hebrewCalendar = app(HebrewCalendarService::class);
    }

    public function collection(): Collection
    {
        $query = Yahrzeit::with('members');

        // Month filter (used by Reports section)
        if ($this->month) {
            $query->whereIn('hebrew_month_of_death', $this->monthNames($this->month));
        }

        // Search filter (used by Yahrzeit index page)
        if ($this->search) {
            $query->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('hebrew_name', 'like', "%{$this->search}%")
                    ->orWhereHas('members', function ($memberQuery) {
                        $memberQuery->where('first_name', 'like', "%{$this->search}%")
                            ->orWhere('last_name', 'like', "%{$this->search}%")
                            ->orWhere('hebrew_name', 'like', "%{$this->search}%")
                            ->orWhere('member_yahrzeit.relationship', 'like', "%{$this->search}%");
                    });
            });
        }

        // Date range filter (used by Yahrzeit index page)
        if ($this->startDate && $this->endDate) {
            $searchDates = $this->hebrewCalendar->getHebrewDatesBetween($this->startDate, $this->endDate);

            $query->where(function ($q) use ($searchDates) {
                foreach ($searchDates as $date) {
                    $q->orWhere(function ($q2) use ($date) {
                        $q2->where('hebrew_day_of_death', $date['day'])
                           ->where('hebrew_month_of_death', $date['month']);
                    });
                }
            });
        }

        $order = array_flip(self::MONTH_ORDER);

        return $query->get()
            ->sortBy([
                fn ($a, $b) => ($order[$a->hebrew_month_of_death] ?? 99) <=> ($order[$b->hebrew_month_of_death] ?? 99),
                fn ($a, $b) => (int) $a->hebrew_day_of_death <=> (int) $b->hebrew_day_of_death,
                fn ($a, $b) => strcasecmp((string) $a->name, (string) $b->name),
            ])
            ->values();
    }

    /**
     * The stored month names a report choice covers. Takes a name ("Nisan") or, from
     * older bookmarks and API callers, a month number, read as a regular year.
     */
    private function monthNames(string $month): array
    {
        $name = $this->hebrewCalendar->canonicalMonthName($month) ?? $month;

        return self::MONTH_FILTERS[$name] ?? [$name];
    }

    public function headings(): array
    {
        return [
            'ID',
            'Name',
            'Hebrew Name',
            'Hebrew Day',
            'Hebrew Month',
            'Hebrew Year',
            'Gregorian Date',
            'Observance Type',
            'Associated Members',
            'Relationships',
            'Notes',
            'Created At',
        ];
    }

    public function map($yahrzeit): array
    {
        $memberNames = $yahrzeit->members->map(function ($member) {
            return $member->first_name.' '.$member->last_name;
        })->join(', ');

        $relationships = $yahrzeit->members->map(function ($member) {
            return $member->pivot->relationship ?? '';
        })->filter()->join(', ');

        return [
            $yahrzeit->id,
            $yahrzeit->name,
            $yahrzeit->hebrew_name,
            $yahrzeit->hebrew_day_of_death,
            $yahrzeit->hebrew_month_of_death,
            $yahrzeit->hebrew_year_of_death,
            $this->nextObservanceDate($yahrzeit),
            $yahrzeit->observance_type,
            $memberNames,
            $relationships,
            $yahrzeit->notes,
            $yahrzeit->created_at ? $yahrzeit->created_at->format('Y-m-d H:i:s') : '',
        ];
    }

    private function nextObservanceDate(Yahrzeit $yahrzeit): string
    {
        $fallback = $yahrzeit->date_of_death?->format('Y-m-d') ?? '';

        if (! $yahrzeit->hebrew_day_of_death || ! $yahrzeit->hebrew_month_of_death) {
            return $fallback;
        }

        $hebrewYear = null;
        if ($yahrzeit->hebrew_year_of_death) {
            $hebrewYear = (int) $yahrzeit->hebrew_year_of_death;
        }

        $month = is_numeric($yahrzeit->hebrew_month_of_death)
            ? (int) $yahrzeit->hebrew_month_of_death
            : $this->hebrewCalendar->getMonthNumberFromName(
                $yahrzeit->hebrew_month_of_death,
                $hebrewYear,
            );

        if (! $month) {
            return $fallback;
        }

        $nextDate = null;
        try {
            $nextDate = $this->hebrewCalendar->getNextYahrzeitDate(
                (int) $yahrzeit->hebrew_day_of_death,
                (string) $month,
            );
        } catch (\Throwable) {
            // Use the original date when the Hebrew date cannot be converted.
        }

        return $nextDate ?? $fallback;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
