<?php

namespace App\Services\PurimBaskets;

use App\Models\BasketCampaign;

/** What a sender pays: the price for each person, up to the campaign's price for sending to everyone. */
class BasketPrice
{
    public static function total(BasketCampaign $campaign, int $people): float
    {
        $total = round((float) $campaign->price * $people, 2);

        return self::isLimited($campaign, $people) ? (float) $campaign->all_price : $total;
    }

    public static function isLimited(BasketCampaign $campaign, int $people): bool
    {
        return $campaign->all_price !== null && round((float) $campaign->price * $people, 2) > (float) $campaign->all_price;
    }
}
