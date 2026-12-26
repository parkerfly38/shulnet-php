<?php

namespace App\Services\EmailDelivery;

use App\Mail\CampaignMail;
use App\Models\CampaignEmail;
use App\Models\EmailCampaign;
use App\Models\EmailDelivery;
use App\Models\Member;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Sends a campaign email to the campaign's confirmed subscribers and records each one. */
class CampaignSender
{
    /**
     * The email stays pending if every attempt failed, so it can be sent again.
     *
     * @return array{sent: int, skipped: int, failed: int}
     */
    public function send(EmailCampaign $campaign, CampaignEmail $email): array
    {
        $result = [EmailDelivery::SENT => 0, EmailDelivery::SKIPPED => 0, EmailDelivery::FAILED => 0];

        foreach ($campaign->confirmedSubscribers()->get() as $member) {
            if ($member->email && $delivery = $this->claim($email, $member)) {
                $result[$this->deliver($campaign, $email, $member, $delivery)]++;
            }
        }

        if ($result[EmailDelivery::FAILED] === 0 || $email->deliveries()->whereNotNull('sent_at')->exists()) {
            $email->markAsSent();
        }

        return $result;
    }

    /** Null when an earlier run that was interrupted already handled this member. */
    private function claim(CampaignEmail $email, Member $member): ?EmailDelivery
    {
        $key = ['campaign_email_id' => $email->id, 'member_id' => $member->id];
        $delivery = EmailDelivery::createOrFirst($key, ['email' => $member->email, 'token' => Str::random(40), 'status' => EmailDelivery::SENDING]);

        if ($delivery->wasRecentlyCreated) {
            return $delivery;
        }

        $retry = EmailDelivery::whereKey($delivery->id)->where('status', EmailDelivery::FAILED)->whereNull('sent_at')
            ->update(['status' => EmailDelivery::SENDING, 'email' => $member->email, 'error' => null]);

        return $retry ? $delivery->refresh() : null;
    }

    /** @return string the outcome: sent, skipped or failed */
    private function deliver(EmailCampaign $campaign, CampaignEmail $email, Member $member, EmailDelivery $delivery): string
    {
        $unsubscribeUrl = route('campaigns.unsubscribe.show', ['token' => $campaign->unsubscribeToken($member->id)]);

        try {
            Mail::to($member->email)->send(new CampaignMail($campaign, $email, $member, $unsubscribeUrl, $delivery->token));
        } catch (BouncedAddressException $e) {
            $delivery->update(['status' => EmailDelivery::SKIPPED, 'error' => $e->getMessage()]);

            return EmailDelivery::SKIPPED;
        } catch (\Throwable $e) {
            Log::error("Failed to send campaign email {$email->id} to {$member->email}: ".$e->getMessage());
            $delivery->update(['status' => EmailDelivery::FAILED, 'error' => Str::limit($e->getMessage(), 250, '')]);

            return EmailDelivery::FAILED;
        }

        $delivery->update(['sent_at' => now()]);
        // The provider may have reported on it already.
        EmailDelivery::whereKey($delivery->id)->where('status', EmailDelivery::SENDING)->update(['status' => EmailDelivery::SENT]);

        return EmailDelivery::SENT;
    }
}
