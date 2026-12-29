<?php

namespace App\Services\GLBatches;

use App\Models\ChartOfAccount;
use App\Models\GLBatch;
use Illuminate\Support\Collection;

/**
 * A batch's entries as journal entries: one per day, one line per account and side. No names, so members' and
 * donors' giving stays in ShulNET.
 */
class Journal
{
    /** Intuit says an import must have fewer than 1,000 rows, and the headings are one. */
    public const MAX_LINES = 998;

    /**
     * @param  iterable<array{entry_date: string, lines: array}>  $entries
     * @return Collection<int, array{date: string, account_id: ?int, code: string, name: string, debit: int, credit: int, count: int}>
     */
    public static function lines(iterable $entries): Collection
    {
        $lines = [];

        foreach ($entries as $entry) {
            foreach ($entry['lines'] as $line) {
                $side = $line['cents'] > 0 ? 'debit' : 'credit';
                $key = implode('|', [$entry['entry_date'], $side, $line['account_id'] ?? '', $line['code']]);
                $lines[$key] ??= [
                    'date' => $entry['entry_date'], 'account_id' => $line['account_id'],
                    'code' => $line['code'], 'name' => $line['name'], 'debit' => 0, 'credit' => 0, 'count' => 0,
                ];
                $lines[$key][$side] += abs($line['cents']);
                $lines[$key]['count']++;
            }
        }

        // Debits before credits, the way journals are read.
        return collect($lines)->sortBy(fn (array $line) => [$line['date'], $line['credit'] > 0, $line['code']])->values();
    }

    /** The same lines added up by account, for people to check. */
    public static function byAccount(Collection $lines): Collection
    {
        return $lines->groupBy(fn (array $line) => ($line['account_id'] ?? '').'|'.$line['code'])
            ->map(fn (Collection $own) => [
                'code' => $own[0]['code'], 'name' => $own[0]['name'],
                'debit' => $own->sum('debit') / 100, 'credit' => $own->sum('credit') / 100,
            ])->sortBy('code')->values();
    }

    /** A file for QuickBooks Online: Settings > Import data > Journal entries. */
    public static function quickBooksCsv(GLBatch $batch): string
    {
        $lines = self::lines($batch->entries->map(fn ($entry) => [
            'entry_date' => $entry->entry_date->toDateString(), 'lines' => $entry->lines,
        ]));
        // Read now, not when the batch was made, so a name QuickBooks rejects can be fixed and the file downloaded again.
        $names = ChartOfAccount::whereIn('id', $lines->pluck('account_id')->unique()->values())->get()
            ->mapWithKeys(fn (ChartOfAccount $account) => [$account->id => $account->quickbooks_name ?: $account->account_name]);
        $days = $lines->pluck('date')->unique()->values()->flip();

        $file = fopen('php://temp', 'r+');
        fputcsv($file, ['Journal No.', 'Journal Date', 'Account Name', 'Description', 'Debits', 'Credits'], escape: '');
        foreach ($lines as $line) {
            fputcsv($file, [
                $batch->number.'-'.($days[$line['date']] + 1),
                date('m/d/Y', strtotime($line['date'])),
                $names[$line['account_id']] ?? $line['name'],
                "ShulNET {$batch->number}: {$line['name']} ({$line['count']})",
                $line['debit'] ? number_format($line['debit'] / 100, 2, '.', '') : '',
                $line['credit'] ? number_format($line['credit'] / 100, 2, '.', '') : '',
            ], escape: '');
        }
        rewind($file);

        return stream_get_contents($file);
    }
}
