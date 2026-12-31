<?php

namespace App\Http\Controllers;

use App\Models\EmailCampaign;
use App\Models\Member;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The unsubscribe link in email campaign messages. Opening it asks for confirmation, so link
 * scanners that open every link don't unsubscribe anyone. Mail apps' one-click unsubscribe
 * (RFC 8058) posts to the same address; the routes are exempt from CSRF because the token is the proof.
 */
class CampaignUnsubscribeController extends Controller
{
    public function __construct(protected SettingsService $settings) {}

    public function show(string $token)
    {
        [$campaign, $member, $subscription] = $this->subscriptionOr404($token);

        return $this->page($token, $campaign, $member, $subscription->status === 'unsubscribed' ? 'done' : 'confirm');
    }

    public function unsubscribe(Request $request, string $token)
    {
        [$campaign, $member, $subscription] = $this->subscriptionOr404($token);

        if ($subscription->status !== 'unsubscribed') {
            DB::table('campaign_subscriptions')->where('id', $subscription->id)->update([
                'status' => 'unsubscribed',
                'unsubscribed_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // One-click requests from mail apps only need a success status, not a page.
        if ($request->input('List-Unsubscribe') === 'One-Click') {
            return response('', 200);
        }

        return $this->page($token, $campaign, $member, 'done');
    }

    public function resubscribe(string $token)
    {
        [$campaign, $member, $subscription] = $this->subscriptionOr404($token);

        if ($subscription->status === 'unsubscribed') {
            DB::table('campaign_subscriptions')->where('id', $subscription->id)->update([
                'status' => 'confirmed',
                'confirmed_at' => $subscription->confirmed_at ?? now(),
                'unsubscribed_at' => null,
                'updated_at' => now(),
            ]);
        }

        return $this->page($token, $campaign, $member, 'resubscribed');
    }

    /**
     * Links sent before tokens used plain campaign and member ids, which anyone could guess.
     * They no longer unsubscribe anyone; the page explains how to unsubscribe instead.
     */
    public function legacy()
    {
        return response()->view('campaigns.unsubscribe', [
            'state' => 'legacy',
            'organization' => $this->settings->organizationName(),
        ]);
    }

    private function subscriptionOr404(string $token): array
    {
        [$campaignId, $memberId] = EmailCampaign::idsFromUnsubscribeToken($token) ?? abort(404);

        $subscription = DB::table('campaign_subscriptions')
            ->where('email_campaign_id', $campaignId)
            ->where('member_id', $memberId)
            ->first() ?? abort(404);

        return [EmailCampaign::findOrFail($campaignId), Member::findOrFail($memberId), $subscription];
    }

    private function page(string $token, EmailCampaign $campaign, Member $member, string $state)
    {
        return response()->view('campaigns.unsubscribe', [
            'token' => $token,
            'campaign' => $campaign,
            'email' => $member->email,
            'state' => $state,
            'organization' => $this->settings->organizationName(),
        ]);
    }
}
