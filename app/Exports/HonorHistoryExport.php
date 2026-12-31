<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** The honor history page as a workbook. */
class HonorHistoryExport implements Export, WithMultipleSheets
{
    /** @param list<HonorHistorySheet> $sheets */
    private function __construct(private readonly array $sheets) {}

    /** @param Collection<int, array> $rows from HonorHistory::received() */
    public static function received(Collection $rows): self
    {
        return new self([
            new HonorHistorySheet(__('By member'), [__('Member'), __('Honors received'), __('Last honor')],
                $rows->map(fn (array $row) => [$row['name'], $row['count'], $row['last']])),
            new HonorHistorySheet(__('Each honor'), [__('Date'), __('Member'), __('Honor'), __('Torah portion')],
                $rows->flatMap(fn (array $row) => array_map(fn (array $honor) => [$honor['date'], $row['name'], $honor['honor'], $honor['portion']], $row['honors']))
                    ->sortByDesc(0)->values()),
        ]);
    }

    /** @param Collection<int, array> $rows from HonorHistory::waiting() */
    public static function waiting(Collection $rows): self
    {
        return new self([
            new HonorHistorySheet(__('Not honored'), [__('Member'), __('Last honor'), __('Next honor')],
                $rows->map(fn (array $row) => [$row['name'], $row['last'] ?? __('Never'), $row['next']])),
        ]);
    }

    public function sheets(): array
    {
        return $this->sheets;
    }
}
