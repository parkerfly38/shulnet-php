<?php

namespace App\Services\PersonalDates;

use App\Models\Yahrzeit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** The office's decision on yahrzeits members added. */
class YahrzeitReview
{
    /** Waiting for a decision, oldest first. */
    public function pending(): Builder
    {
        return Yahrzeit::unofficial()->where('review_status', Yahrzeit::PENDING)->orderBy('created_at')->orderBy('id');
    }

    /**
     * Official yahrzeits that may be for the same person, such as one a sibling already has.
     *
     * @return Collection<int, Yahrzeit>
     */
    public function matches(Yahrzeit $yahrzeit): Collection
    {
        return Yahrzeit::with('members:id,first_name,last_name')
            ->where(fn (Builder $query) => $query
                ->where('name', $yahrzeit->name)
                ->orWhere(fn (Builder $date) => $date
                    ->where('hebrew_day_of_death', $yahrzeit->hebrew_day_of_death)
                    ->where('hebrew_month_of_death', 'like', $yahrzeit->hebrew_month_of_death)))
            ->orderBy('name')
            ->limit(10)
            ->get();
    }

    /** Adds it to the official list or, given one already there, links the member to that instead. */
    public function accept(int $id, ?Yahrzeit $existing = null): void
    {
        DB::transaction(function () use ($id, $existing) {
            $yahrzeit = $this->lock($id);

            if (! $existing) {
                $yahrzeit->forceFill(['review_status' => Yahrzeit::OFFICIAL])->save();

                return;
            }

            $linked = $existing->members()->pluck('members.id');
            foreach ($yahrzeit->members as $member) {
                if (! $linked->contains($member->id)) {
                    $existing->members()->attach($member, ['relationship' => $member->pivot->relationship]);
                }
            }
            $yahrzeit->delete();
        });
    }

    /** The member keeps it as a private date. */
    public function decline(int $id): void
    {
        DB::transaction(fn () => $this->lock($id)->forceFill(['review_status' => Yahrzeit::DECLINED])->save());
    }

    private function lock(int $id): Yahrzeit
    {
        return $this->pending()->lockForUpdate()->findOrFail($id);
    }
}
