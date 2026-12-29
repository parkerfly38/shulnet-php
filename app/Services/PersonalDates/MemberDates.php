<?php

namespace App\Services\PersonalDates;

use App\Models\Member;
use App\Models\PersonalEvent;
use App\Models\Yahrzeit;
use App\Services\Events\AllDayEntry;
use App\Services\HebrewCalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** One member's own dates: birthdays and anniversaries they added, and their yahrzeits, official or not. */
class MemberDates
{
    public function __construct(private readonly Occurrences $occurrences, private readonly HebrewCalendarService $hebrew) {}

    /** @return Collection<int, Yahrzeit> */
    public function yahrzeits(Member $member): Collection
    {
        return $member->yahrzeits()->withoutGlobalScope(Yahrzeit::OFFICIAL_ONLY)->get();
    }

    /**
     * What falls on a range of days, soonest first. For this member's own screens and feed only.
     *
     * @return list<AllDayEntry>
     */
    public function between(Member $member, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = [];

        foreach ($member->personalEvents()->get() as $event) {
            $title = $event->type === 'birthday' ? __('Birthday: :name', ['name' => $event->name]) : __('Anniversary: :name', ['name' => $event->name]);
            foreach ($this->occurrences->ofEvent($event, $from, $to) as $date) {
                $entries[] = $this->entry('personal', $event, $date, $title, $event->calendar === 'hebrew');
            }
        }

        foreach ($this->yahrzeits($member) as $yahrzeit) {
            foreach ($this->occurrences->ofYahrzeit($yahrzeit, $from, $to) as $date) {
                $entries[] = $this->entry('yahrzeit', $yahrzeit, $date, __('Yahrzeit: :name', ['name' => $yahrzeit->name]), true);
            }
        }

        usort($entries, fn (AllDayEntry $a, AllDayEntry $b) => [$a->date, $a->title] <=> [$b->date, $b->title]);

        return $entries;
    }

    /** @param  array<string, mixed>  $data  validated by PersonalDateRequest */
    public function add(Member $member, array $data): void
    {
        if ($data['type'] !== 'yahrzeit') {
            $member->personalEvents()->create($data);

            return;
        }

        DB::transaction(function () use ($member, $data) {
            $yahrzeit = (new Yahrzeit($this->yahrzeitFields($data)))->forceFill(['review_status' => Yahrzeit::PENDING]);
            $yahrzeit->save();
            $yahrzeit->members()->attach($member, ['relationship' => $data['relationship']]);
        });
    }

    /** A changed yahrzeit goes back to the office, also when it was declined before. Official ones can't be changed here. */
    public function updateYahrzeit(Member $member, int $id, array $data): void
    {
        DB::transaction(function () use ($member, $id, $data) {
            $yahrzeit = $member->unofficialYahrzeits()->lockForUpdate()->findOrFail($id);
            $yahrzeit->fill($this->yahrzeitFields($data))->forceFill(['review_status' => Yahrzeit::PENDING])->save();
            $member->unofficialYahrzeits()->updateExistingPivot($id, ['relationship' => $data['relationship']]);
        });
    }

    /** @return array<string, mixed> */
    private function yahrzeitFields(array $data): array
    {
        $civil = $data['calendar'] === 'gregorian' ? sprintf('%04d-%02d-%02d', $data['year'], $data['month'], $data['day']) : null;
        $hebrew = $civil ? $this->hebrew->gregorianToHebrew($civil) : $data;

        return [
            'name' => $data['name'],
            'hebrew_name' => $data['hebrew_name'] ?? null,
            'date_of_death' => $civil,
            'hebrew_day_of_death' => $hebrew['day'],
            'hebrew_month_of_death' => $hebrew['month'],
            'hebrew_year_of_death' => $hebrew['year'] ?? null,
            'observance_type' => 'standard',
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function entry(string $kind, PersonalEvent|Yahrzeit $source, CarbonImmutable $date, string $title, bool $hebrew): AllDayEntry
    {
        return new AllDayEntry(
            // One per year, so an edit moves the same entry.
            uid: "{$kind}-{$source->id}-".($hebrew ? $this->hebrew->gregorianToHebrew($date->toDateString())['year'] : $date->year),
            date: $date,
            title: $title,
            modified: CarbonImmutable::parse($source->updated_at ?? now()),
            description: $hebrew ? __('Begins at sunset the evening before.') : null,
        );
    }
}
