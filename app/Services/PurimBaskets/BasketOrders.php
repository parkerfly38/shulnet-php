<?php

namespace App\Services\PurimBaskets;

use App\Exceptions\BasketException;
use App\Models\BasketCampaign;
use App\Models\BasketOrder;
use App\Models\Member;
use App\Services\MemberDirectory\DirectoryPolicy;
use Illuminate\Support\Facades\DB;

/** Saves and removes a sender's order. Nothing is invoiced until the campaign is closed, see CampaignClosing. */
class BasketOrders
{
    public function __construct(private readonly BasketPeople $people, private readonly CampaignClosing $closing) {}

    /**
     * Save a member's only order in the campaign, replacing what they chose before.
     *
     * @param  array{card_name: string, send_to_all: bool, reciprocate: bool, recipient_ids: list<int>}  $choices
     * @param  bool  $byOffice  the office can also order for members outside the ordering dates, and once the campaign is
     *                          closed can add a late order, which is invoiced right away
     *
     * @throws BasketException
     */
    public function save(BasketCampaign $campaign, Member $member, array $choices, bool $byOffice = false): BasketOrder
    {
        return DB::transaction(function () use ($campaign, $member, $choices, $byOffice) {
            // Locked, so an order can't slip in while the campaign is being closed.
            $campaign = BasketCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            $order = $campaign->orders()->with('gifts')->where('member_id', $member->id)->first();

            if (! $byOffice && ! $campaign->takesOrders()) {
                throw new BasketException(__('Basket orders are closed. Please contact the office.'));
            }
            if ($campaign->closed_at && $order) {
                throw new BasketException(__('This order has already been invoiced and can\'t be changed.'));
            }
            if (! DirectoryPolicy::isEligible($member)) {
                throw new BasketException(__('Only current adult members can send baskets.'));
            }

            $picked = $choices['send_to_all'] ? [] : $this->picks($campaign, $member, $order, $choices['recipient_ids'], $byOffice);
            if (! $choices['send_to_all'] && ! $choices['reciprocate'] && $picked === []) {
                throw new BasketException(__('Choose at least one person.'));
            }

            $order ??= new BasketOrder(['basket_campaign_id' => $campaign->id, 'member_id' => $member->id]);
            $order->fill([
                'card_name' => $choices['card_name'],
                'send_to_all' => $choices['send_to_all'],
                'reciprocate' => $choices['reciprocate'],
            ])->save();

            $order->gifts()->delete();
            $order->addGifts($picked);

            if ($campaign->closed_at) {
                $this->closing->closeLateOrder($campaign, $order);
            }

            return $order;
        });
    }

    /** @throws BasketException */
    public function delete(BasketOrder $order, bool $byOffice = false): void
    {
        DB::transaction(function () use ($order, $byOffice) {
            $campaign = BasketCampaign::whereKey($order->basket_campaign_id)->lockForUpdate()->firstOrFail();

            if ($campaign->closed_at || (! $byOffice && ! $campaign->takesOrders())) {
                throw new BasketException(__('Basket orders are closed, so this order can\'t be removed.'));
            }

            $order->delete();
        });
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function picks(BasketCampaign $campaign, Member $sender, ?BasketOrder $order, array $ids, bool $byOffice): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $allowed = ($byOffice ? $this->people->recipients($campaign) : $this->people->shownToMembers($campaign))->pluck('id')->all();

        // Someone already on the order can stay, such as a person the office added who isn't in the directory.
        $kept = array_intersect($order?->gifts->pluck('member_id')->all() ?? [], $this->people->recipients($campaign)->pluck('id')->all());

        if (array_diff($ids, $allowed, $kept) !== [] || in_array($sender->id, $ids, true)) {
            throw new BasketException(__('Someone you chose is no longer on the list. Please check your choices.'));
        }

        return $ids;
    }
}
