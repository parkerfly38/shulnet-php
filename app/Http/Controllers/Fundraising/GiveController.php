<?php

namespace App\Http\Controllers\Fundraising;

use App\Http\Controllers\Controller;
use App\Models\Donor;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Pledge;
use App\Models\Setting;
use App\Services\Fundraising\CampaignReportService;
use App\Services\Fundraising\FundraisingOutreachService;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * The public giving page (/give/{slug}), its thermometer widget, and online gifts.
 */
class GiveController extends Controller
{
    /** Processors whose card form works for someone without a member login. */
    private const PUBLIC_PROCESSORS = ['stripe', 'authorize_net'];

    public function __construct(protected CampaignReportService $reports) {}

    private function publicCampaign(string $slug): FundraisingCampaign
    {
        $campaign = FundraisingCampaign::with('giftLevels')->where('slug', $slug)->firstOrFail();
        abort_unless($campaign->is_public && $campaign->status !== 'draft', 404);

        return $campaign;
    }

    public function show(Request $request, string $slug)
    {
        $campaign = $this->publicCampaign($slug);
        $summary = $this->reports->summary($campaign);
        $processor = PaymentService::activeProcessor();
        $member = $request->user()?->member;

        return Inertia::render('give/show', [
            'campaign' => [
                'name' => $campaign->name,
                'slug' => $campaign->slug,
                'description' => $campaign->description,
                'goal' => (float) $campaign->goal_amount,
                'ends_on' => $campaign->ends_on?->toDateString(),
                'accepting_gifts' => $campaign->isAcceptingGifts(),
                'gift_levels' => $campaign->giftLevels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'amount' => (float) $l->amount, 'description' => $l->description])->values(),
            ],
            'progress' => [
                'raised' => $summary['raised'],
                'committed' => $summary['committed'],
                'donor_count' => $summary['donor_count'],
                'percent' => $summary['committed_percent_of_goal'],
            ],
            'donorWall' => $campaign->show_donor_wall ? $this->reports->donorWall($campaign) : null,
            'payment' => [
                'enabled' => PaymentService::onlinePaymentsEnabled() && in_array($processor, self::PUBLIC_PROCESSORS, true),
                'processor' => $processor,
                'stripePublicKey' => $processor === 'stripe'
                    ? (Setting::where('key', 'stripe_public_key')->value('value') ?: config('services.stripe.public_key'))
                    : null,
            ],
            'member' => $member ? [
                'first_name' => $member->first_name, 'last_name' => $member->last_name, 'email' => $member->email,
            ] : null,
            'thanks' => $request->session()->get('gift_thanks'),
        ]);
    }

    public function store(Request $request, string $slug, PaymentService $payments, FundraisingOutreachService $outreach)
    {
        $campaign = $this->publicCampaign($slug);

        if (! $campaign->isAcceptingGifts()) {
            return back()->with('error', 'This campaign is not accepting gifts right now.');
        }

        $processor = $payments->getActiveProcessor();

        if (! PaymentService::onlinePaymentsEnabled() || ! in_array($processor, self::PUBLIC_PROCESSORS, true)) {
            return back()->with('error', 'Online giving is not available. Please contact the office to give.');
        }

        // A filled honeypot means a bot; answer as if it worked and do nothing.
        if (filled($request->input('website'))) {
            return redirect()->route('give.show', $slug);
        }

        $validated = $request->validate([
            'amount' => 'required|numeric|min:1|max:100000',
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'address_line_1' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:100',
            'zip' => 'nullable|string|max:20',
            'dedication_type' => ['nullable', Rule::in(Pledge::DEDICATION_TYPES)],
            'dedication_name' => 'nullable|required_if:dedication_type,honor,memory|string|max:255',
            'is_anonymous' => 'nullable|boolean',
            'payment_method_id' => Rule::requiredIf($processor === 'stripe'),
            'card_number' => [Rule::requiredIf($processor === 'authorize_net'), 'nullable', 'string', 'max:25'],
            'expiration_date' => [Rule::requiredIf($processor === 'authorize_net'), 'nullable', 'string', 'max:7'],
            'cvv' => [Rule::requiredIf($processor === 'authorize_net'), 'nullable', 'string', 'max:4'],
        ]);

        $member = $request->user()?->member;
        $amount = round((float) $validated['amount'], 2);

        $result = $payments->processPayment($amount, array_filter([
            'description' => $campaign->name.' gift',
            'member_id' => $member?->id,
            'payment_method_id' => $validated['payment_method_id'] ?? null,
            'card_number' => $validated['card_number'] ?? null,
            'expiration_date' => $validated['expiration_date'] ?? null,
            'cvv' => $validated['cvv'] ?? null,
        ]));

        if (! ($result['success'] ?? false)) {
            Log::warning('Online gift declined for campaign '.$campaign->id.': '.($result['error'] ?? 'unknown'));

            return back()->with('error', 'Your payment did not go through: '.($result['error'] ?? 'please check your card details and try again.'));
        }

        $donorId = $member ? null : Donor::findOrCreateFrom([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'address_line_1' => $validated['address_line_1'] ?? null,
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? null,
            'zip' => $validated['zip'] ?? null,
        ])->id;

        $type = $validated['dedication_type'] ?? 'none';

        $gift = Gift::create([
            'campaign_id' => $campaign->id,
            'member_id' => $member?->id,
            'donor_id' => $donorId,
            'amount' => $amount,
            'received_on' => now()->toDateString(),
            'method' => 'online',
            'reference' => $result['transaction_id'] ?? null,
            'dedication_type' => $type,
            'dedication_name' => $type === 'none' ? null : ($validated['dedication_name'] ?? null),
            'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
        ]);

        // The receipt goes out right away; if email fails, the gift stays on the "not yet thanked" list.
        try {
            $outreach->sendThankYous([$gift]);
        } catch (\App\Services\Fundraising\EmailNotConfiguredException) {
            // Staff will see it on the not-yet-thanked list.
        }

        return redirect()->route('give.show', $slug)->with('gift_thanks', [
            'amount' => $amount,
            'first_name' => $validated['first_name'],
            'email' => $gift->giver_email,
        ]);
    }

    /**
     * A small progress thermometer for embedding in the synagogue's website with an iframe.
     */
    public function widget(string $slug)
    {
        $campaign = $this->publicCampaign($slug);
        $summary = $this->reports->summary($campaign);

        return response()->view('fundraising.widget', [
            'campaign' => $campaign,
            'summary' => $summary,
            'currency' => app(\App\Services\SettingsService::class)->getCurrency(),
            'giveUrl' => route('give.show', $slug),
        ]);
    }
}
