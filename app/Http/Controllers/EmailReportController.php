<?php

namespace App\Http\Controllers;

use App\Models\CampaignEmail;
use App\Models\EmailCampaign;
use App\Models\EmailDelivery;
use App\Services\EmailDelivery\CampaignStats;
use App\Services\EmailDelivery\DeliverySettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Who got a campaign email, and who opened it. */
class EmailReportController extends Controller
{
    public function __invoke(Request $request, EmailCampaign $campaign, CampaignEmail $email, CampaignStats $stats): Response
    {
        abort_unless((int) $email->campaign_id === $campaign->id, 404);
        $filters = $request->validate(['status' => ['nullable', Rule::in(EmailDelivery::STATUSES)]]);

        return Inertia::render('campaigns/emails/report', [
            'campaign' => $campaign->only('id', 'name'),
            'email' => $email->only('id', 'subject', 'sent_at'),
            'stats' => $stats->for([$email->id])[$email->id] ?? null,
            'status' => $filters['status'] ?? null,
            'reporting' => DeliverySettings::reporting(),
            'tracking' => DeliverySettings::tracking(),
            'deliveries' => $email->deliveries()->with('member:id,first_name,last_name')
                ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->orderBy('email')->orderBy('id')->paginate(50)->withQueryString(),
        ]);
    }
}
