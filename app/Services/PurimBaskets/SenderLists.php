<?php

namespace App\Services\PurimBaskets;

use App\Models\BasketCampaign;
use App\Models\Member;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Each recipient of a closed campaign, with everyone who sent to them. The labels and cards print this. */
class SenderLists
{
    /** @return Collection<int, array{name: string, address: list<string>, senders: list<string>}> by recipient's name */
    public function for(BasketCampaign $campaign): Collection
    {
        $senders = DB::table('basket_gifts')
            ->join('basket_orders', 'basket_orders.id', '=', 'basket_gifts.basket_order_id')
            ->join('members', 'members.id', '=', 'basket_orders.member_id')
            ->where('basket_orders.basket_campaign_id', $campaign->id)
            ->orderBy('members.last_name')->orderBy('members.first_name')->orderBy('basket_orders.id')
            ->get(['basket_gifts.member_id as recipient_id', 'basket_orders.card_name'])
            ->groupBy('recipient_id');

        return Member::query()
            ->whereIn('id', DB::table('basket_gifts')
                ->join('basket_orders', 'basket_orders.id', '=', 'basket_gifts.basket_order_id')
                ->where('basket_orders.basket_campaign_id', $campaign->id)
                ->select('basket_gifts.member_id'))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->get()
            ->toBase()
            ->map(fn (Member $member) => [
                'name' => BasketPeople::name($member),
                'address' => array_values(array_filter([
                    $member->address_line_1,
                    $member->address_line_2,
                    implode(', ', array_filter([$member->city, trim($member->state.' '.$member->zip)])),
                ])),
                'senders' => $senders[$member->id]->pluck('card_name')->all(),
            ]);
    }
}
