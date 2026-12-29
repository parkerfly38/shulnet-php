<?php

namespace Database\Seeders;

use App\Models\GabbaiAssignment;
use App\Services\HonorHistory\HonorHistory;
use Carbon\CarbonInterface;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/**
 * Past honors, so the honor history has people honored often, people who have waited long, and people never honored.
 */
class HonorHistorySeeder extends Seeder
{
    use SeedsDemoData;

    /** Not the first two aliyot, which go to a Kohen and a Levi. */
    private const HONORS = ['3', '4', 'M', 'Hagbah'];

    private const WEEKS = 40;

    public function run(): void
    {
        $members = $this->demoMembers(12);
        // The last three of these are never honored; the two before them not in the last half year.
        [$regulars, $waiting] = [$members->slice(0, 7)->values(), $members->slice(7, 2)->values()];

        $shabbat = HonorHistory::today()->previous(CarbonInterface::SATURDAY);
        $turn = 0;

        for ($week = 0; $week < self::WEEKS; $week += 2) {
            $people = $week < 28 ? $regulars : $waiting->concat($regulars);

            foreach (self::HONORS as $honor) {
                GabbaiAssignment::firstOrCreate(
                    ['date' => $shabbat->subWeeks($week)->toDateString(), 'honor' => $honor],
                    ['member_id' => $people[$turn++ % $people->count()]->id]
                );
            }
        }
    }
}
