<?php

namespace App\Services\HonorHistory;

use App\Models\GabbaiAssignment;
use App\Models\Member;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Who has had honors, and who has gone without. A date still to come is not yet an honor received. */
class HonorHistory
{
    private const BAR_MITZVAH = 13;

    /** Today, at the synagogue. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(ICalendar::timezone())->startOfDay();
    }

    /**
     * Everyone honored between two dates, most honors first. The last date looks at all time, with the same kind of honor.
     *
     * @return Collection<int, array{member_id: int, name: string, count: int, last: string, honors: list<array{date: string, honor: string, portion: ?string}>}>
     */
    public function received(string $from, string $to, ?string $type = null, ?int $memberId = null): Collection
    {
        $honors = $this->honors($type)
            ->with('member:id,first_name,last_name')
            ->whereBetween('date', [$from, min($to, self::today()->toDateString())])
            ->when($memberId, fn (Builder $query) => $query->where('member_id', $memberId))
            ->orderByDesc('date')->orderBy('id')
            ->get()
            // Older saves could leave the same honor twice.
            ->unique(fn (GabbaiAssignment $honor) => $honor->member_id.'|'.$honor->date->toDateString().'|'.HonorTypes::key($honor->honor));
        $last = $this->lastDates($type);

        return $honors->toBase()->groupBy('member_id')
            ->map(fn (Collection $own, int $id) => [
                'member_id' => $id,
                'name' => $this->name($own->first()->member),
                'count' => $own->count(),
                'last' => $last[$id],
                'honors' => $own->map(fn (GabbaiAssignment $honor) => [
                    'date' => $honor->date->toDateString(),
                    'honor' => HonorTypes::name($honor->honor),
                    'portion' => $honor->portion,
                ])->values()->all(),
            ])
            ->sortBy([['count', 'desc'], ['name', 'asc']])
            ->values();
    }

    /**
     * Current members with no honor in the last so many months: never honored first, then the longest wait.
     *
     * @return Collection<int, array{member_id: int, name: string, last: ?string, next: ?string}>
     */
    public function waiting(int $months, ?string $type = null, ?int $memberId = null): Collection
    {
        $since = self::today()->subMonthsNoOverflow($months)->toDateString();
        $last = $this->lastDates($type);
        $next = $this->dates($this->honors($type)->where('date', '>', self::today()->toDateString()), 'min');

        return Member::query()
            ->where('member_type', 'member')->where('deceased', false)
            ->where(fn (Builder $query) => $query->whereNull('dob')
                ->orWhereDate('dob', '<=', self::today()->subYears(self::BAR_MITZVAH)->toDateString()))
            ->when($memberId, fn (Builder $query) => $query->whereKey($memberId))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get(['id', 'first_name', 'last_name'])
            ->toBase()
            ->filter(fn (Member $member) => ! isset($last[$member->id]) || $last[$member->id] <= $since)
            ->map(fn (Member $member) => [
                'member_id' => $member->id,
                'name' => $this->name($member),
                'last' => $last[$member->id] ?? null,
                'next' => $next[$member->id] ?? null,
            ])
            ->sortBy(fn (array $row) => $row['last'] ?? '')
            ->values();
    }

    /** @return array<int, string> each member's latest honor up to today */
    private function lastDates(?string $type): array
    {
        return $this->dates($this->honors($type)->where('date', '<=', self::today()->toDateString()), 'max');
    }

    /** @return array<int, string> dates by member ID */
    private function dates(Builder $honors, string $pick): array
    {
        return $honors->toBase()->groupBy('member_id')
            ->selectRaw("member_id, {$pick}(date) as picked")->pluck('picked', 'member_id')
            ->map(fn (string $date) => substr($date, 0, 10))->all();
    }

    /** @return Builder<GabbaiAssignment> */
    private function honors(?string $type): Builder
    {
        return GabbaiAssignment::query()->whereNotNull('member_id')
            ->when($type !== null, fn (Builder $query) => $query->whereIn('honor', HonorTypes::spellings($type)));
    }

    private function name(Member $member): string
    {
        return trim($member->first_name.' '.$member->last_name);
    }
}
