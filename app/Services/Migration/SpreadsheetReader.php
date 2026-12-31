<?php

namespace App\Services\Migration;

use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Reads the first sheet of a CSV or Excel file: the header row, then each non-empty row keyed by header.
 */
class SpreadsheetReader
{
    /**
     * @return array{headers: list<string>, rows: list<array{line: int, values: array<string, mixed>}>}
     */
    public function read(string $path, string $disk = 'local'): array
    {
        $sheet = Excel::toArray(new class implements Import {}, $path, $disk)[0] ?? [];
        $headerRow = array_shift($sheet) ?? [];

        $headers = [];
        foreach ($headerRow as $index => $header) {
            $name = trim((string) $header);
            $name = $name === '' ? 'Column '.($index + 1) : $name;
            // Repeated header names get a suffix so each column stays mappable.
            $unique = $name;
            for ($n = 2; in_array($unique, $headers, true); $n++) {
                $unique = "{$name} ({$n})";
            }
            $headers[$index] = $unique;
        }

        $rows = [];
        foreach ($sheet as $offset => $cells) {
            if (collect($cells)->every(fn ($cell) => $cell === null || trim((string) $cell) === '')) {
                continue;
            }

            $values = [];
            foreach ($headers as $index => $header) {
                $values[$header] = $cells[$index] ?? null;
            }

            $rows[] = ['line' => $offset + 2, 'values' => $values];
        }

        return ['headers' => array_values($headers), 'rows' => $rows];
    }
}
