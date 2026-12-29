<?php

namespace App\Exports;

use App\Models\GLBatch;
use App\Models\GLBatchEntry;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Every line of a GL batch, with who paid and how. For checking, and for software other than QuickBooks. */
class GLBatchExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    public function __construct(private readonly GLBatch $batch) {}

    public function collection(): Collection
    {
        return $this->batch->entries->toBase()->flatMap(fn (GLBatchEntry $entry) => array_map(fn (array $line) => [
            $this->batch->number,
            $entry->entry_date->toDateString(),
            $line['code'],
            $line['name'],
            (str_starts_with($entry->source, 'undo:') ? 'Correction: ' : '').$line['description'],
            max(0, $line['cents']) / 100,
            max(0, -$line['cents']) / 100,
            $entry->reference,
            $entry->member_id,
            $entry->name,
            ucfirst(str_replace('_', ' ', $entry->method)),
            $entry->transaction_id,
        ], $entry->lines));
    }

    public function headings(): array
    {
        return [
            'Batch Number', 'Transaction Date', 'GL Account Code', 'GL Account Name', 'Description', 'Debit Amount',
            'Credit Amount', 'Reference (Invoice #)', 'Member ID', 'Member Name', 'Payment Method', 'Transaction ID',
        ];
    }

    public function title(): string
    {
        return 'GL Batch '.$this->batch->number;
    }

    /** Donors type their own names on the giving page, so text is never read as a formula. */
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
