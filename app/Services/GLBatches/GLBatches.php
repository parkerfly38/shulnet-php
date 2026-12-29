<?php

namespace App\Services\GLBatches;

use App\Models\GLBatch;
use App\Models\GLBatchEntry;
use App\Services\Statements\PaymentRecords;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Making, marking and voiding batches. */
class GLBatches
{
    /** @return array{entries: Collection, lines: Collection, problems: list<string>, earlier: int} */
    public function preview(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $unposted = new UnpostedEntries(new BatchAccounts);
        $entries = $unposted->between($start, $end);
        $lines = Journal::lines($entries);
        $first = GLBatch::whereNull('voided_at')->min('start_date');
        $first = $first ? CarbonImmutable::parse($first)->startOfDay() : null;

        return [
            'entries' => $entries,
            'lines' => $lines,
            'problems' => $this->problems($entries, $lines),
            // Recorded late, with a date inside a period already covered.
            'earlier' => $first?->lessThan($start) ? $unposted->countReceived($first, $start->subDay()) : 0,
        ];
    }

    public function create(CarbonImmutable $start, CarbonImmutable $end, ?string $number, string $by): GLBatch
    {
        try {
            return DB::transaction(function () use ($start, $end, $number, $by) {
                $preview = $this->preview($start, $end);
                $problems = $preview['entries']->isEmpty() ? [__('There is nothing new to put in a batch for these dates.')] : $preview['problems'];

                if ($problems) {
                    throw ValidationException::withMessages(['batch' => $problems]);
                }

                $batch = GLBatch::create([
                    'number' => $number ?: $this->nextNumber(),
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'total_debits' => $preview['lines']->sum('debit') / 100,
                    'entry_count' => $preview['entries']->count(),
                    'created_by_name' => $by,
                ]);
                $batch->entries()->createMany($preview['entries']);

                return $batch;
            });
        } catch (UniqueConstraintViolationException) {
            // Someone else made a batch at the same moment, and the database kept the money from being in both.
            throw ValidationException::withMessages(['batch' => __('Another batch was made at the same time. Check the list and try again.')]);
        }
    }

    public function markPosted(GLBatch $batch, bool $posted): void
    {
        $this->change($batch, function (GLBatch $batch) use ($posted) {
            $batch->update(['posted_at' => $posted ? ($batch->posted_at ?? now()) : null]);
        });
    }

    /** Release everything in the batch, so it can go in another. The number stays used. */
    public function void(GLBatch $batch): void
    {
        $this->change($batch, function (GLBatch $batch) {
            if ($batch->posted_at) {
                throw ValidationException::withMessages(['batch' => __('This batch is marked as entered in your accounting software. Delete it there and clear the mark first.')]);
            }

            $corrections = $batch->entries()->pluck('source')->map(UnpostedEntries::undoOf(...));
            $later = $corrections->chunk(500)
                ->flatMap(fn (Collection $some) => GLBatchEntry::whereIn('source', $some->values())->where('gl_batch_id', '!=', $batch->id)->pluck('gl_batch_id'))
                ->first();

            if ($later) {
                throw ValidationException::withMessages(['batch' => __('Batch :number corrects something in this one. Void that batch first.', ['number' => GLBatch::find($later)->number])]);
            }

            $batch->entries()->delete();
            $batch->update(['voided_at' => now()]);
        });
    }

    /** The dates to offer next: from where the last batch stopped, through yesterday. */
    public function nextDates(): array
    {
        $today = PaymentRecords::today();
        $last = GLBatch::whereNull('voided_at')->max('end_date');
        $start = $last ? CarbonImmutable::parse($last)->startOfDay()->addDay()->min($today) : $today->subMonthNoOverflow()->startOfMonth();

        return [$start, $last ? $today->subDay()->max($start) : $start->endOfMonth()->startOfDay()];
    }

    private function change(GLBatch $batch, callable $change): void
    {
        DB::transaction(function () use ($batch, $change) {
            $batch = GLBatch::lockForUpdate()->findOrFail($batch->id);

            if ($batch->voided_at) {
                throw ValidationException::withMessages(['batch' => __('This batch was voided.')]);
            }

            $change($batch);
        });
    }

    /** One more than the highest number so far. Not taken from the ID, because databases skip IDs and a gap looks like a lost batch. */
    private function nextNumber(): string
    {
        $highest = GLBatch::where('number', 'like', 'GL-%')->pluck('number')
            ->map(fn (string $number) => preg_match('/^GL-(\d{5,9})$/', $number, $match) ? (int) $match[1] : 0)->max() ?? 0;

        return 'GL-'.str_pad((string) ($highest + 1), 5, '0', STR_PAD_LEFT);
    }

    /** @return list<string> what must be fixed before these entries can be a batch */
    private function problems(Collection $entries, Collection $lines): array
    {
        $missing = fn (callable $side) => $entries->filter(fn (array $entry) => collect($entry['lines'])
            ->contains(fn (array $line, int $i) => $line['account_id'] === null && $side($i, $entry)));
        // The first line is always the deposit side. A correction repeats lines that were already complete.
        $noDeposit = $missing(fn (int $i, array $entry) => $i === 0);
        $noIncome = $missing(fn (int $i, array $entry) => $i > 0);

        return array_values(array_filter([
            $noDeposit->isEmpty() ? null : __('Choose the account that money is deposited to, under Accounts for batches.'),
            $noIncome->isEmpty() ? null : __('No GL account for: :list. Set one on the invoice line or campaign, or choose an account for income without one.', [
                'list' => $noIncome->map(fn (array $entry) => $entry['reference'] ?: $entry['name'])->filter()->unique()->take(10)->implode(', ')
                    .($noIncome->count() > 10 ? '…' : ''),
            ]),
            $lines->count() <= Journal::MAX_LINES ? null : __('These dates make more lines than QuickBooks can import at once. Choose fewer days.'),
        ]));
    }
}
