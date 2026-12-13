<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\FundraisingCampaign;
use App\Models\Pledge;
use App\Services\Fundraising\PledgeService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * "My Pledges" in the member portal: what a member has pledged and paid, and pledging to open campaigns.
 */
class PledgeController extends Controller
{
    public function index(Request $request)
    {
        $member = $request->user()->member;
        abort_unless($member, 403, 'You must have a member profile to view pledges.');

        $pledges = Pledge::with(['campaign', 'invoiceItems.invoice'])->withSum('gifts', 'amount')
            ->where('member_id', $member->id)->latest('pledged_on')->get()
            ->map(fn (Pledge $p) => [
                'id' => $p->id,
                'campaign' => $p->campaign->name,
                'amount' => (float) $p->amount,
                'paid' => $p->paid_amount,
                'balance' => $p->balance,
                'status' => $p->status,
                'schedule' => $p->schedule,
                'installments' => $p->installments,
                'pledged_on' => $p->pledged_on->toDateString(),
                'dedication' => $p->dedication_text,
                'invoices' => $p->invoiceItems->pluck('invoice')->filter()->unique('id')->sortBy('due_date')->values()->map(fn ($i) => [
                    'id' => $i->id,
                    'invoice_number' => $i->invoice_number,
                    'due_date' => $i->due_date->toDateString(),
                    'total' => (float) $i->total,
                    'balance' => $i->balance,
                    'status' => $i->status,
                ]),
            ]);

        $gifts = $member->gifts()->with('campaign')->latest('received_on')->limit(50)->get()
            ->map(fn ($g) => [
                'id' => $g->id,
                'campaign' => $g->campaign->name,
                'amount' => (float) $g->amount,
                'received_on' => $g->received_on->toDateString(),
                'method' => $g->method,
            ]);

        $open = FundraisingCampaign::with('giftLevels')->where('status', 'active')->orderBy('ends_on')->get()
            ->filter->isAcceptingGifts()->values()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description,
                'is_public' => $c->is_public,
                'gift_levels' => $c->giftLevels->map(fn ($l) => ['name' => $l->name, 'amount' => (float) $l->amount])->values(),
            ]);

        return Inertia::render('member/pledges', [
            'pledges' => $pledges,
            'gifts' => $gifts,
            'campaigns' => $open,
        ]);
    }

    public function store(Request $request, PledgeService $service)
    {
        $member = $request->user()->member;
        abort_unless($member, 403, 'You must have a member profile to make a pledge.');

        $validated = $request->validate([
            'campaign_id' => 'required|exists:fundraising_campaigns,id',
            'amount' => 'required|numeric|min:1|max:1000000',
            'schedule' => ['required', Rule::in(Pledge::SCHEDULES)],
            'installments' => 'required_unless:schedule,one_time|nullable|integer|min:2|max:36',
            'dedication_type' => ['nullable', Rule::in(Pledge::DEDICATION_TYPES)],
            'dedication_name' => 'nullable|required_if:dedication_type,honor,memory|string|max:255',
            'is_anonymous' => 'nullable|boolean',
        ]);

        $campaign = FundraisingCampaign::findOrFail($validated['campaign_id']);

        if (! $campaign->isAcceptingGifts()) {
            return back()->with('error', 'This campaign is not accepting pledges right now.');
        }

        $type = $validated['dedication_type'] ?? 'none';

        $service->createPledge($campaign, [
            'member_id' => $member->id,
            'amount' => $validated['amount'],
            'schedule' => $validated['schedule'],
            'installments' => $validated['schedule'] === 'one_time' ? 1 : (int) $validated['installments'],
            'first_due_on' => now()->toDateString(),
            'dedication_type' => $type,
            'dedication_name' => $type === 'none' ? null : ($validated['dedication_name'] ?? null),
            'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
        ]);

        return redirect()->route('member.pledges')->with('success', 'Thank you! Your pledge is recorded. You can pay it from My Invoices or below.');
    }
}
