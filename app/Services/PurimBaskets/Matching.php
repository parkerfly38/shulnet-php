<?php

namespace App\Services\PurimBaskets;

use App\Models\BasketCampaign;
use App\Models\BasketGift;
use App\Models\BasketOrder;
use Illuminate\Support\Collection;

/** Works out who each order reaches: the people chosen, everyone, and those owed a basket in return. Writes nothing. */
class Matching
{
    public function __construct(private readonly BasketPeople $people) {}

    /**
     * Every order in a campaign that isn't closed yet.
     *
     * One pass is enough: a returned basket goes only to someone who already sent one, so it is never itself returned.
     *
     * @return Collection<int, array{chosen: list<int>, returned: list<int>}> by order ID
     */
    public function forCampaign(BasketCampaign $campaign): Collection
    {
        $eligible = $this->people->recipients($campaign)->pluck('id')->all();
        $orders = $campaign->orders()->with('gifts')->orderBy('id')->get()->keyBy('id');

        $chosen = $orders->map(fn (BasketOrder $order) => $this->chosen($order, $eligible));
        $sendersTo = [];
        foreach ($orders as $id => $order) {
            foreach ($chosen[$id] as $recipient) {
                $sendersTo[$recipient][] = $order->member_id;
            }
        }

        return $orders->map(fn (BasketOrder $order, int $id) => [
            'chosen' => $chosen[$id],
            'returned' => $this->returned($order, $chosen[$id], $sendersTo[$order->member_id] ?? [], $eligible),
        ]);
    }

    /**
     * One order added after closing. It returns baskets already sent to this member; nobody else's order changes.
     *
     * @return array{chosen: list<int>, returned: list<int>}
     */
    public function forLateOrder(BasketCampaign $campaign, BasketOrder $order): array
    {
        $eligible = $this->people->recipients($campaign)->pluck('id')->all();
        $chosen = $this->chosen($order, $eligible);
        $senders = BasketGift::query()
            ->join('basket_orders', 'basket_orders.id', '=', 'basket_gifts.basket_order_id')
            ->where('basket_orders.basket_campaign_id', $campaign->id)
            ->where('basket_gifts.member_id', $order->member_id)
            ->pluck('basket_orders.member_id')->all();

        return ['chosen' => $chosen, 'returned' => $this->returned($order, $chosen, $senders, $eligible)];
    }

    /** @return list<int> */
    private function chosen(BasketOrder $order, array $eligible): array
    {
        $ids = $order->send_to_all ? $eligible : array_intersect($order->gifts->pluck('member_id')->all(), $eligible);

        return array_values(array_diff($ids, [$order->member_id]));
    }

    /** @return list<int> */
    private function returned(BasketOrder $order, array $chosen, array $senders, array $eligible): array
    {
        return $order->reciprocate ? array_values(array_diff(array_intersect($senders, $eligible), $chosen)) : [];
    }
}
