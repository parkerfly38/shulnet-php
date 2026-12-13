<?php

namespace App\Services\Fundraising;

use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Member;
use App\Models\Pledge;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Totals, donor lists and reports for a fundraising campaign. Everything is computed from pledges and
 * gifts, so the dashboard, the donor list and the exports always agree.
 */
class CampaignReportService
{
    public const AGING_BUCKETS = ['current', '1_30', '31_60', '61_90', 'over_90'];

    /**
     * @return array<string, mixed>
     */
    public function summary(FundraisingCampaign $campaign): array
    {
        $campaign->loadMissing('giftLevels');
        $pledges = $this->pledges($campaign);
        $gifts = $campaign->gifts()->get();
        $donors = $this->donors($campaign);

        $raised = round((float) $gifts->sum('amount'), 2);
        $pledged = round((float) $pledges->sum('amount'), 2);
        $outstanding = round((float) $pledges->sum(fn (Pledge $p) => $p->balance), 2);
        $goal = (float) $campaign->goal_amount;
        // Committed counts each pledge once, plus gifts that were not against a pledge.
        $committed = round($pledged + (float) $gifts->whereNull('pledge_id')->sum('amount'), 2);

        $eligible = $this->eligibleMembers()->count();
        $memberDonors = $donors->whereNotNull('member_id')->count();

        return [
            'goal' => $goal,
            'raised' => $raised,
            'pledged' => $pledged,
            'committed' => $committed,
            'outstanding' => $outstanding,
            'percent_of_goal' => $goal > 0 ? round($raised / $goal * 100, 1) : null,
            'committed_percent_of_goal' => $goal > 0 ? round($committed / $goal * 100, 1) : null,
            'donor_count' => $donors->count(),
            'pledge_count' => $pledges->count(),
            'gift_count' => $gifts->count(),
            'average_gift' => $donors->count() ? round($donors->sum('committed') / $donors->count(), 2) : 0,
            'participation_rate' => $eligible > 0 ? round($memberDonors / $eligible * 100, 1) : null,
            'member_donors' => $memberDonors,
            'eligible_members' => $eligible,
            'unthanked_gifts' => $gifts->whereNull('thanked_at')->count(),
            'by_level' => $this->byLevel($campaign, $donors),
            'by_method' => $gifts->groupBy('method')
                ->map(fn (Collection $g, string $method) => ['method' => $method, 'count' => $g->count(), 'amount' => round((float) $g->sum('amount'), 2)])
                ->values(),
        ];
    }

    /**
     * One row per giver: what they pledged, what they've paid, and the gift level that reaches.
     */
    public function donors(FundraisingCampaign $campaign): Collection
    {
        $campaign->loadMissing('giftLevels');
        $pledges = $this->pledges($campaign)->load(['member', 'donor']);
        $gifts = $campaign->gifts()->with(['member', 'donor'])->get();

        $keys = $pledges->pluck('giver_key')->merge($gifts->pluck('giver_key'))->unique();

        return $keys->map(function (string $key) use ($pledges, $gifts, $campaign) {
            $theirPledges = $pledges->where('giver_key', $key);
            $theirGifts = $gifts->where('giver_key', $key);
            $sample = $theirPledges->first() ?? $theirGifts->first();

            $pledged = round((float) $theirPledges->sum('amount'), 2);
            $paid = round((float) $theirGifts->sum('amount'), 2);
            $outright = round((float) $theirGifts->whereNull('pledge_id')->sum('amount'), 2);
            $committed = round($pledged + $outright, 2);
            $level = $campaign->levelFor($committed);

            return [
                'key' => $key,
                'member_id' => $sample->member_id,
                'donor_id' => $sample->donor_id,
                'name' => $sample->giver_name,
                'email' => $sample->giver_email,
                'is_anonymous' => (bool) ($theirPledges->contains('is_anonymous', true) || $theirGifts->contains('is_anonymous', true)),
                'pledged' => $pledged,
                'paid' => $paid,
                'committed' => $committed,
                'balance' => round((float) $theirPledges->sum(fn (Pledge $p) => $p->balance), 2),
                'level' => $level?->name,
                'last_gift_on' => $theirGifts->max('received_on')?->toDateString(),
                'unthanked' => $theirGifts->whereNull('thanked_at')->count(),
                'dedications' => $theirPledges->pluck('dedication_text')->merge($theirGifts->pluck('dedication_text'))->filter()->unique()->values(),
            ];
        })->sortByDesc('committed')->values();
    }

    /** Members who could give: current members, living, with an email to reach them. */
    public function eligibleMembers()
    {
        return Member::query()
            ->where('member_type', 'member')
            ->where(fn ($q) => $q->where('deceased', false)->orWhereNull('deceased'));
    }

    /**
     * Current members with no pledge or gift in this campaign yet.
     */
    public function notYetGiven(FundraisingCampaign $campaign): Collection
    {
        $given = $this->givingMemberIds($campaign);

        return $this->eligibleMembers()
            ->whereNotIn('id', $given)
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'email', 'phone1']);
    }

    /**
     * People who gave to the comparison campaign (usually last year's) but not to this one.
     */
    public function lapsed(FundraisingCampaign $campaign): Collection
    {
        if (! $campaign->compareCampaign) {
            return collect();
        }

        $current = $this->donors($campaign)->pluck('key')->flip();

        return $this->donors($campaign->compareCampaign)
            ->reject(fn (array $row) => isset($current[$row['key']]))
            ->values();
    }

    /**
     * This campaign side by side with its comparison campaign.
     */
    public function comparison(FundraisingCampaign $campaign): ?array
    {
        $previous = $campaign->compareCampaign;

        if (! $previous) {
            return null;
        }

        $now = $this->summary($campaign);
        $before = $this->summary($previous);
        $previousKeys = $this->donors($previous)->pluck('key');
        $currentKeys = $this->donors($campaign)->pluck('key')->flip();
        $retained = $previousKeys->filter(fn ($key) => isset($currentKeys[$key]))->count();

        $metrics = ['goal', 'raised', 'committed', 'donor_count', 'average_gift', 'participation_rate'];

        return [
            'previous' => ['id' => $previous->id, 'name' => $previous->name],
            'rows' => collect($metrics)->map(fn ($metric) => [
                'metric' => $metric,
                'current' => $now[$metric],
                'previous' => $before[$metric],
                'change' => ($before[$metric] ?? 0) > 0 && $now[$metric] !== null
                    ? round(($now[$metric] - $before[$metric]) / $before[$metric] * 100, 1)
                    : null,
            ])->values(),
            'retained_donors' => $retained,
            'retention_rate' => $previousKeys->count() ? round($retained / $previousKeys->count() * 100, 1) : null,
            'new_donors' => $currentKeys->count() - $retained,
        ];
    }

    /**
     * Unpaid pledge money by how late it is. Each pledge's installments are due on its schedule;
     * payments cover the earliest installments first.
     */
    public function pledgeAging(FundraisingCampaign $campaign, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $totals = array_fill_keys(self::AGING_BUCKETS, 0.0);
        $rows = [];

        foreach ($this->pledges($campaign)->load(['member', 'donor']) as $pledge) {
            $paidLeft = $pledge->paid_amount;
            $byBucket = array_fill_keys(self::AGING_BUCKETS, 0.0);

            foreach ($pledge->installmentPlan() as $installment) {
                $covered = min($paidLeft, $installment['amount']);
                $paidLeft = round($paidLeft - $covered, 2);
                $unpaid = round($installment['amount'] - $covered, 2);

                if ($unpaid <= 0) {
                    continue;
                }

                $daysLate = $installment['due_on']->copy()->startOfDay()->diffInDays($asOf, false);
                $bucket = match (true) {
                    $daysLate <= 0 => 'current',
                    $daysLate <= 30 => '1_30',
                    $daysLate <= 60 => '31_60',
                    $daysLate <= 90 => '61_90',
                    default => 'over_90',
                };
                $byBucket[$bucket] += $unpaid;
            }

            if (array_sum($byBucket) <= 0) {
                continue;
            }

            foreach ($byBucket as $bucket => $amount) {
                $totals[$bucket] = round($totals[$bucket] + $amount, 2);
            }

            $rows[] = [
                'pledge_id' => $pledge->id,
                'name' => $pledge->giver_name,
                'email' => $pledge->giver_email,
                'member_id' => $pledge->member_id,
                'pledged' => (float) $pledge->amount,
                'paid' => $pledge->paid_amount,
                'buckets' => array_map(fn ($v) => round($v, 2), $byBucket),
                'overdue' => round(array_sum($byBucket) - $byBucket['current'], 2),
            ];
        }

        usort($rows, fn ($a, $b) => $b['overdue'] <=> $a['overdue']);

        return ['totals' => $totals, 'rows' => $rows];
    }

    /**
     * The donor wall: names grouped by gift level, highest first, anonymous givers counted but not named.
     */
    public function donorWall(FundraisingCampaign $campaign): array
    {
        $campaign->loadMissing('giftLevels');
        $donors = $this->donors($campaign);
        $groups = [];

        foreach ($campaign->giftLevels->sortByDesc(fn ($l) => (float) $l->amount) as $level) {
            $inLevel = $donors->where('level', $level->name);
            $groups[] = [
                'level' => $level->name,
                'names' => $inLevel->where('is_anonymous', false)->pluck('name')->sort()->values(),
                'anonymous' => $inLevel->where('is_anonymous', true)->count(),
            ];
        }

        $unleveled = $donors->whereNull('level');
        $groups[] = [
            'level' => $campaign->giftLevels->isEmpty() ? 'Our Donors' : 'Friends',
            'names' => $unleveled->where('is_anonymous', false)->pluck('name')->sort()->values(),
            'anonymous' => $unleveled->where('is_anonymous', true)->count(),
        ];

        return array_values(array_filter($groups, fn ($g) => $g['names']->isNotEmpty() || $g['anonymous'] > 0));
    }

    /**
     * Every gift a giver made in a calendar year, across all campaigns, for the year-end tax receipt.
     *
     * @return Collection<string, Collection<int, Gift>> keyed by giver key
     */
    public function giftsForYear(int $year): Collection
    {
        return Gift::with(['member', 'donor', 'campaign'])
            ->whereYear('received_on', $year)
            ->orderBy('received_on')
            ->get()
            ->groupBy('giver_key');
    }

    private function pledges(FundraisingCampaign $campaign): Collection
    {
        return $campaign->pledges()->where('status', '!=', 'cancelled')->withSum('gifts', 'amount')->get();
    }

    private function givingMemberIds(FundraisingCampaign $campaign): Collection
    {
        return $campaign->pledges()->where('status', '!=', 'cancelled')->whereNotNull('member_id')->pluck('member_id')
            ->merge($campaign->gifts()->whereNotNull('member_id')->pluck('member_id'))
            ->unique()->values();
    }

    private function byLevel(FundraisingCampaign $campaign, Collection $donors): Collection
    {
        return $campaign->giftLevels->sortByDesc(fn ($l) => (float) $l->amount)->values()
            ->map(fn ($level) => [
                'level' => $level->name,
                'amount' => (float) $level->amount,
                'donors' => $donors->where('level', $level->name)->count(),
                'committed' => round((float) $donors->where('level', $level->name)->sum('committed'), 2),
            ])
            ->push([
                'level' => 'Below lowest level',
                'amount' => 0.0,
                'donors' => $donors->whereNull('level')->count(),
                'committed' => round((float) $donors->whereNull('level')->sum('committed'), 2),
            ]);
    }
}
