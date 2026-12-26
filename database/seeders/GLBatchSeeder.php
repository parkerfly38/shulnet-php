<?php

namespace Database\Seeders;

use App\Models\GLBatch;
use App\Services\GLBatches\BatchAccounts;
use App\Services\GLBatches\GLBatches;
use App\Services\Statements\PaymentRecords;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/**
 * Accounts for QuickBooks batches, and a batch for each of the last two months: one already entered in the
 * accounting software, one waiting. Run after every seeder that records money.
 */
class GLBatchSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(GLBatches $batches): void
    {
        if (GLBatch::exists()) {
            return;
        }

        if (BatchAccounts::deposits() === []) {
            $undeposited = $this->account('1050')->id;
            BatchAccounts::save(
                [BatchAccounts::DEFAULT_METHOD => $this->account('1000')->id, 'check' => $undeposited, 'cash' => $undeposited],
                $this->account('4950')->id,
            );
        }

        foreach ([2, 1] as $monthsAgo) {
            $month = PaymentRecords::today()->startOfMonth()->subMonths($monthsAgo);
            [$start, $end] = [$month, $month->endOfMonth()->startOfDay()];

            if ($batches->preview($start, $end)['entries']->isEmpty()) {
                continue;
            }

            $batch = $batches->create($start, $end, null, $this->admin()->name);
            $batches->markPosted($batch, $monthsAgo === 2);
        }
    }
}
