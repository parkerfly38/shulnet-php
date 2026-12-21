<?php

namespace App\Services\Migration;

use App\Models\MigrationImport;

/**
 * What the mapping screen shows for an uploaded file: sample rows, and for each value-mapped field the
 * distinct values found in its column with the ShulNET choice each one maps to.
 */
class MigrationPreview
{
    private const SAMPLE_ROWS = 5;

    private const MAX_DISTINCT_VALUES = 200;

    public function __construct(
        private readonly MigrationRegistry $registry,
        private readonly SpreadsheetReader $reader,
    ) {}

    /**
     * @return array{sample_rows: list<array<string, mixed>>, value_maps: list<array{field: string, label: string, column: string, options: list<array{value: string, label: string}>, values: list<array{raw: string, count: int, mapped: ?string}>, truncated: bool}>}
     */
    public function build(MigrationImport $import): array
    {
        $rows = $this->reader->read($import->path)['rows'];

        return [
            'sample_rows' => array_map(fn (array $row) => $row['values'], array_slice($rows, 0, self::SAMPLE_ROWS)),
            'value_maps' => $this->valueMaps($import, $rows),
        ];
    }

    /**
     * Value maps pre-filled with name matches, kept wherever the user already chose something.
     *
     * @return array<string, array<string, string>>
     */
    public function suggestedValueMaps(MigrationImport $import): array
    {
        $maps = $import->value_maps ?? [];

        foreach ($this->valueMaps($import, $this->reader->read($import->path)['rows']) as $editor) {
            foreach ($editor['values'] as $value) {
                // A value the user cleared on purpose is stored as null and stays unmapped.
                if (! array_key_exists($value['raw'], $maps[$editor['field']] ?? [])) {
                    $suggested = $this->registry->suggestValue($value['raw'], $editor['options']);
                    if ($suggested !== null) {
                        $maps[$editor['field']][$value['raw']] = $suggested;
                    }
                }
            }
        }

        return $maps;
    }

    private function valueMaps(MigrationImport $import, array $rows): array
    {
        $importer = $this->registry->importer($import->entity);
        $columnMap = $import->column_map ?? [];
        $current = $import->value_maps ?? [];
        $editors = [];

        foreach ($importer->valueMaps() as $field => $meta) {
            $column = $columnMap[$field] ?? null;

            if (! $column) {
                continue;
            }

            $counts = collect($rows)
                ->map(fn (array $row) => Values::text($row['values'][$column] ?? null))
                ->filter()
                ->countBy();

            $editors[] = [
                'field' => $field,
                'label' => $meta['label'],
                'column' => $column,
                'options' => $meta['options'],
                'values' => $counts->sortKeys()->take(self::MAX_DISTINCT_VALUES)
                    ->map(fn (int $count, string $raw) => ['raw' => $raw, 'count' => $count, 'mapped' => $current[$field][$raw] ?? null])
                    ->values()->all(),
                'truncated' => $counts->count() > self::MAX_DISTINCT_VALUES,
            ];
        }

        return $editors;
    }
}
