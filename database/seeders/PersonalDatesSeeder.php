<?php

namespace Database\Seeders;

use App\Models\Yahrzeit;
use App\Services\PersonalDates\MemberDates;
use App\Services\PersonalDates\YahrzeitReview;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/** Dates members added themselves, with yahrzeits waiting for the office to review. */
class PersonalDatesSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(MemberDates $dates, YahrzeitReview $review): void
    {
        [$portalMember, $other] = $this->demoMembers(2)->all();

        if ($portalMember->personalEvents()->exists()) {
            return;
        }

        $dates->add($portalMember, ['type' => 'birthday', 'name' => 'Rachel', 'calendar' => 'gregorian', 'day' => 15, 'month' => '3', 'year' => 2015]);
        $dates->add($portalMember, ['type' => 'birthday', 'name' => 'Grandma Ruth', 'calendar' => 'hebrew', 'day' => 9, 'month' => 'Shevat', 'year' => null]);
        $dates->add($portalMember, ['type' => 'anniversary', 'name' => 'Mom and Dad', 'calendar' => 'gregorian', 'day' => 12, 'month' => '6', 'year' => 1978]);

        // The office already lists a Miriam Rosen, so its review offers to link the two.
        $dates->add($portalMember, $this->yahrzeit('Miriam Rosen', 'Miriam bat Avraham', 14, 'Tishrei', 5771, 'Aunt'));
        $dates->add($other, $this->yahrzeit('Walter Lang', null, 3, 'Iyar', 5779, 'Friend') + ['notes' => 'A close friend of the family.']);

        $dates->add($portalMember, $this->yahrzeit('Oscar the Cat', null, 20, 'Sivan', 5782, 'Pet'));
        $review->decline(Yahrzeit::unofficial()->where('name', 'Oscar the Cat')->value('id'));
    }

    private function yahrzeit(string $name, ?string $hebrewName, int $day, string $month, int $year, string $relationship): array
    {
        return [
            'type' => 'yahrzeit',
            'name' => $name,
            'hebrew_name' => $hebrewName,
            'calendar' => 'hebrew',
            'day' => $day,
            'month' => $month,
            'year' => $year,
            'relationship' => $relationship,
        ];
    }
}
