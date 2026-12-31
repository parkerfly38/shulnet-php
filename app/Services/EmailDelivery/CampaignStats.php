<?php

namespace App\Services\EmailDelivery;

use App\Models\EmailDelivery;

/** How many people got, opened and clicked campaign emails. */
class CampaignStats
{
    /**
     * @param  iterable<int>  $campaignEmailIds
     * @return array<int, array{sent: int, delivered: int, bounced: int, failed: int, skipped: int, opened: int, clicked: int, complained: int}> by campaign email; none for emails sent before statistics were kept
     */
    public function for(iterable $campaignEmailIds): array
    {
        $status = fn (string $status) => "SUM(CASE WHEN status = '{$status}' THEN 1 ELSE 0 END)";

        return EmailDelivery::whereIn('campaign_email_id', collect($campaignEmailIds))
            ->groupBy('campaign_email_id')
            ->selectRaw(implode(', ', [
                'campaign_email_id',
                'COUNT(sent_at) AS sent',
                $status(EmailDelivery::DELIVERED).' AS delivered',
                $status(EmailDelivery::BOUNCED).' AS bounced',
                $status(EmailDelivery::FAILED).' AS failed',
                $status(EmailDelivery::SKIPPED).' AS skipped',
                'COUNT(opened_at) AS opened',
                'COUNT(clicked_at) AS clicked',
                'COUNT(complained_at) AS complained',
            ]))
            ->toBase()->get()
            ->mapWithKeys(fn (object $row) => [(int) $row->campaign_email_id => array_map(intval(...), array_diff_key((array) $row, ['campaign_email_id' => 0]))])
            ->all();
    }
}
