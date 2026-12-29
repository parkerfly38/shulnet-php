<?php

namespace App\Services\EmailDelivery;

use App\Models\EmailDelivery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Applies what a provider reported. Reports can come late, twice and out of order. */
class ReportRecorder
{
    public function __construct(private readonly Bounces $bounces) {}

    public function record(DeliveryReport $report): void
    {
        if ($report->type === DeliveryReport::BOUNCED) {
            $this->bounces->add($report->email, $report->reason);
        }

        $delivery = $report->token ? EmailDelivery::where('token', $report->token)->first() : null;

        if (! $delivery) {
            return;
        }

        match ($report->type) {
            DeliveryReport::DELIVERED => $this->delivered($delivery),
            DeliveryReport::BOUNCED => $this->gaveUp($delivery, EmailDelivery::BOUNCED, $report->reason),
            DeliveryReport::FAILED => $this->gaveUp($delivery, EmailDelivery::FAILED, $report->reason),
            DeliveryReport::OPENED => $this->engaged($delivery, ['opened_at']),
            // Many mail apps block the image that counts opens, but a click means it was open.
            DeliveryReport::CLICKED => $this->engaged($delivery, ['opened_at', 'clicked_at']),
            DeliveryReport::COMPLAINED => $this->complained($delivery),
        };
    }

    private function delivered(EmailDelivery $delivery): void
    {
        EmailDelivery::whereKey($delivery->id)->whereIn('status', [EmailDelivery::SENDING, EmailDelivery::SENT])
            ->update(['status' => EmailDelivery::DELIVERED]);
    }

    private function gaveUp(EmailDelivery $delivery, string $status, ?string $reason): void
    {
        EmailDelivery::whereKey($delivery->id)->where('status', '!=', EmailDelivery::BOUNCED)
            ->update(['status' => $status, 'error' => $reason === null ? null : Str::limit($reason, 250, '')]);
    }

    /** @param list<string> $columns */
    private function engaged(EmailDelivery $delivery, array $columns): void
    {
        if (! DeliverySettings::tracking()) {
            return;
        }

        $this->delivered($delivery);

        // Only the first time counts.
        foreach ($columns as $column) {
            EmailDelivery::whereKey($delivery->id)->whereNull($column)->update([$column => now()]);
        }
    }

    private function complained(EmailDelivery $delivery): void
    {
        $this->delivered($delivery);

        // Once only, so a repeated report doesn't undo a member's choice to subscribe again.
        if (! EmailDelivery::whereKey($delivery->id)->whereNull('complained_at')->update(['complained_at' => now()])) {
            return;
        }

        DB::table('campaign_subscriptions')
            ->where('email_campaign_id', $delivery->campaignEmail->campaign_id)->where('member_id', $delivery->member_id)
            ->where('status', '!=', 'unsubscribed')
            ->update(['status' => 'unsubscribed', 'unsubscribed_at' => now(), 'updated_at' => now()]);
    }
}
