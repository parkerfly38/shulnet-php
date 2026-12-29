<?php

namespace App\Services\PurimBaskets;

use App\Models\BasketCampaign;
use App\Models\Member;
use App\Services\MemberDirectory\DirectoryPolicy;
use Illuminate\Database\Eloquent\Builder;

/** Who sends and gets baskets. */
class BasketPeople
{
    /** Current adult members, less anyone the office left out: everyone "send to all" reaches. @return Builder<Member> */
    public function recipients(BasketCampaign $campaign): Builder
    {
        return DirectoryPolicy::eligible()
            ->whereNotIn('id', $campaign->left_out ?? [])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id');
    }

    /**
     * The recipients whose names other members may see: not those who asked to be left out of the member directory.
     *
     * @return Builder<Member>
     */
    public function shownToMembers(BasketCampaign $campaign): Builder
    {
        return $this->recipients($campaign)->where(fn (Builder $query) => $query
            ->whereNull('directory_choices')
            ->orWhere('directory_choices->'.DirectoryPolicy::LISTED, true));
    }

    /**
     * @param  Builder<Member>  $query
     * @return list<array{id: int, name: string}>
     */
    public static function names(Builder $query): array
    {
        return $query->get(['id', 'first_name', 'last_name'])
            ->map(fn (Member $member) => ['id' => $member->id, 'name' => self::name($member)])
            ->all();
    }

    public static function name(Member $member): string
    {
        return trim($member->first_name.' '.$member->last_name);
    }
}
