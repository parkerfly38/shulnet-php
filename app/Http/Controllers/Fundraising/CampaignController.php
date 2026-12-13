<?php

namespace App\Http\Controllers\Fundraising;

use App\Http\Controllers\Controller;
use App\Models\ChartOfAccount;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Pledge;
use App\Services\Fundraising\CampaignReportService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class CampaignController extends Controller
{
    public function __construct(protected CampaignReportService $reports) {}

    public function index()
    {
        $campaigns = FundraisingCampaign::withSum('gifts', 'amount')
            ->withCount(['pledges' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get()
            ->map(fn (FundraisingCampaign $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'status' => $c->status,
                'goal_amount' => (float) $c->goal_amount,
                'raised' => round((float) $c->gifts_sum_amount, 2),
                'pledges_count' => $c->pledges_count,
                'starts_on' => $c->starts_on?->toDateString(),
                'ends_on' => $c->ends_on?->toDateString(),
                'is_public' => $c->is_public,
            ]);

        return Inertia::render('admin/fundraising/index', [
            'campaigns' => $campaigns,
            'totals' => [
                'active' => $campaigns->where('status', 'active')->count(),
                'raised_this_year' => round((float) Gift::whereYear('received_on', now()->year)->sum('amount'), 2),
                'outstanding' => round((float) Pledge::where('status', 'active')->withSum('gifts', 'amount')->get()->sum(fn ($p) => $p->balance), 2),
            ],
        ]);
    }

    public function create()
    {
        return Inertia::render('admin/fundraising/form', $this->formProps(new FundraisingCampaign([
            'status' => 'draft',
            'starts_on' => now()->toDateString(),
        ])));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        $campaign = FundraisingCampaign::create($validated);
        $this->syncLevels($campaign, $request->input('gift_levels', []));

        return redirect()->route('fundraising.show', $campaign)->with('success', 'Campaign created.');
    }

    public function show(Request $request, FundraisingCampaign $campaign)
    {
        $campaign->load(['giftLevels', 'compareCampaign', 'glAccount']);

        $pledges = $campaign->pledges()->with(['member', 'donor'])->withSum('gifts', 'amount')->latest('pledged_on')->latest('id')->get()
            ->map(fn (Pledge $p) => [
                'id' => $p->id,
                'giver' => $p->giver_name,
                'member_id' => $p->member_id,
                'donor_id' => $p->donor_id,
                'email' => $p->giver_email,
                'amount' => (float) $p->amount,
                'paid' => $p->paid_amount,
                'balance' => $p->balance,
                'schedule' => $p->schedule,
                'installments' => $p->installments,
                'first_due_on' => $p->first_due_on->toDateString(),
                'pledged_on' => $p->pledged_on->toDateString(),
                'status' => $p->status,
                'dedication_type' => $p->dedication_type,
                'dedication_name' => $p->dedication_name,
                'dedication' => $p->dedication_text,
                'is_anonymous' => $p->is_anonymous,
                'notes' => $p->notes,
            ]);

        $gifts = $campaign->gifts()->with(['member', 'donor'])->latest('received_on')->latest('id')->get()
            ->map(fn (Gift $g) => [
                'id' => $g->id,
                'giver' => $g->giver_name,
                'member_id' => $g->member_id,
                'email' => $g->giver_email,
                'amount' => (float) $g->amount,
                'benefit_value' => (float) $g->benefit_value,
                'received_on' => $g->received_on->toDateString(),
                'method' => $g->method,
                'reference' => $g->reference,
                'pledge_id' => $g->pledge_id,
                'from_invoice' => $g->invoice_item_id !== null,
                'dedication' => $g->dedication_text,
                'is_anonymous' => $g->is_anonymous,
                'thanked_at' => $g->thanked_at?->toDateTimeString(),
                'notes' => $g->notes,
            ]);

        return Inertia::render('admin/fundraising/show', [
            'campaign' => $this->campaignPayload($campaign),
            'summary' => $this->reports->summary($campaign),
            'donors' => $this->reports->donors($campaign),
            'pledges' => $pledges,
            'gifts' => $gifts,
            'notYetGiven' => $this->reports->notYetGiven($campaign),
            'lapsed' => $this->reports->lapsed($campaign),
            'comparison' => $this->reports->comparison($campaign),
            'aging' => $this->reports->pledgeAging($campaign),
            'appeals' => $campaign->appeals()->with('sender:id,name')->latest()->get(),
            'giveUrl' => url('/give/'.$campaign->slug),
            'widgetUrl' => url('/give/'.$campaign->slug.'/widget'),
            'onlinePayments' => PaymentService::onlinePaymentsEnabled(),
            'tab' => $request->query('tab', 'overview'),
        ]);
    }

    public function edit(FundraisingCampaign $campaign)
    {
        return Inertia::render('admin/fundraising/form', $this->formProps($campaign->load('giftLevels')));
    }

    public function update(Request $request, FundraisingCampaign $campaign)
    {
        $campaign->update($this->validated($request, $campaign));
        $this->syncLevels($campaign, $request->input('gift_levels', []));

        return redirect()->route('fundraising.show', $campaign)->with('success', 'Campaign updated.');
    }

    public function destroy(FundraisingCampaign $campaign)
    {
        if ($campaign->gifts()->exists() || $campaign->pledges()->exists()) {
            return back()->with('error', 'This campaign has pledges or gifts. Close it instead of deleting it, so its history stays.');
        }

        $campaign->delete();

        return redirect()->route('fundraising.index')->with('success', 'Campaign deleted.');
    }

    private function validated(Request $request, ?FundraisingCampaign $campaign = null): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => ['nullable', 'string', 'max:255', 'alpha_dash', Rule::unique('fundraising_campaigns', 'slug')->ignore($campaign?->id)],
            'description' => 'nullable|string|max:10000',
            'goal_amount' => 'required|numeric|min:0|max:9999999999',
            'starts_on' => 'nullable|date',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
            'status' => ['required', Rule::in(FundraisingCampaign::STATUSES)],
            'gl_account_id' => 'nullable|exists:chart_of_accounts,id',
            'compare_campaign_id' => ['nullable', 'exists:fundraising_campaigns,id', Rule::notIn(array_filter([$campaign?->id]))],
            'is_public' => 'boolean',
            'show_donor_wall' => 'boolean',
            'thank_you_message' => 'nullable|string|max:2000',
            'gift_levels' => 'array|max:20',
            'gift_levels.*.name' => 'required|string|max:100',
            'gift_levels.*.amount' => 'required|numeric|min:1',
            'gift_levels.*.description' => 'nullable|string|max:255',
        ]);

        unset($validated['gift_levels']);

        if (blank($validated['slug'] ?? null)) {
            $validated['slug'] = $campaign?->slug ?? FundraisingCampaign::uniqueSlug($validated['name']);
        }

        return $validated;
    }

    private function syncLevels(FundraisingCampaign $campaign, array $levels): void
    {
        $campaign->giftLevels()->delete();

        foreach (array_values($levels) as $i => $level) {
            $campaign->giftLevels()->create([
                'name' => $level['name'],
                'amount' => $level['amount'],
                'description' => $level['description'] ?? null,
                'sort_order' => $i,
            ]);
        }
    }

    private function formProps(FundraisingCampaign $campaign): array
    {
        return [
            'campaign' => $campaign->exists ? $this->campaignPayload($campaign) : [
                'name' => '', 'slug' => '', 'description' => '', 'goal_amount' => 0, 'status' => 'draft',
                'starts_on' => now()->toDateString(), 'ends_on' => null, 'gl_account_id' => null, 'compare_campaign_id' => null,
                'is_public' => false, 'show_donor_wall' => false, 'thank_you_message' => '',
                'gift_levels' => [
                    ['name' => 'Chai', 'amount' => 180, 'description' => null],
                    ['name' => 'Patron', 'amount' => 1800, 'description' => null],
                    ['name' => 'Founder', 'amount' => 18000, 'description' => null],
                ],
            ],
            'glAccounts' => ChartOfAccount::active()->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
            'otherCampaigns' => FundraisingCampaign::when($campaign->exists, fn ($q) => $q->where('id', '!=', $campaign->id))
                ->orderByDesc('starts_on')->get(['id', 'name']),
        ];
    }

    private function campaignPayload(FundraisingCampaign $campaign): array
    {
        return [
            'id' => $campaign->id,
            'name' => $campaign->name,
            'slug' => $campaign->slug,
            'description' => $campaign->description,
            'goal_amount' => (float) $campaign->goal_amount,
            'starts_on' => $campaign->starts_on?->toDateString(),
            'ends_on' => $campaign->ends_on?->toDateString(),
            'status' => $campaign->status,
            'gl_account_id' => $campaign->gl_account_id,
            'gl_account' => $campaign->glAccount?->formatted_name,
            'compare_campaign_id' => $campaign->compare_campaign_id,
            'compare_campaign' => $campaign->compareCampaign?->name,
            'is_public' => $campaign->is_public,
            'show_donor_wall' => $campaign->show_donor_wall,
            'thank_you_message' => $campaign->thank_you_message,
            'accepting_gifts' => $campaign->isAcceptingGifts(),
            'gift_levels' => $campaign->giftLevels->map(fn ($l) => [
                'id' => $l->id, 'name' => $l->name, 'amount' => (float) $l->amount, 'description' => $l->description,
            ])->values(),
        ];
    }
}
