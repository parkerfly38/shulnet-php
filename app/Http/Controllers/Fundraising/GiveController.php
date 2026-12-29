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
use App\Services\Payments\AuthorizeNetEcheck;
use App\Services\Payments\BankPaymentException;
use App\Services\Payments\BankPayments;
use App\Services\Payments\StripeAch;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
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
                'achEnabled' => BankPayments::enabled(),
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

        $bank = $request->input('method') === 'bank';

        if ($bank && ! BankPayments::enabled()) {
            return back()->with('error', 'Bank payments are not available. Please give by card.');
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
            'payment_method_id' => Rule::requiredIf(! $bank && $processor === 'stripe'),
            'card_number' => [Rule::requiredIf(! $bank && $processor === 'authorize_net'), 'nullable', 'string', 'max:25'],
            'expiration_date' => [Rule::requiredIf(! $bank && $processor === 'authorize_net'), 'nullable', 'string', 'max:7'],
            'cvv' => [Rule::requiredIf(! $bank && $processor === 'authorize_net'), 'nullable', 'string', 'max:4'],
            // Bank account (ACH): Stripe confirms in the browser and sends its intent; Authorize.Net takes the account here.
            'payment_intent_id' => [Rule::requiredIf($bank && $processor === 'stripe'), 'nullable', 'string', 'max:255'],
            'account_name' => [Rule::requiredIf($bank && $processor === 'authorize_net'), 'nullable', 'string', 'max:100'],
            'routing_number' => [Rule::requiredIf($bank && $processor === 'authorize_net'), 'nullable', 'regex:/^\\d{9}$/'],
            'account_number' => [Rule::requiredIf($bank && $processor === 'authorize_net'), 'nullable', 'regex:/^\\d{4,17}$/'],
            'account_type' => [Rule::requiredIf($bank && $processor === 'authorize_net'), 'nullable', Rule::in(AuthorizeNetEcheck::ACCOUNT_TYPES)],
            'authorized' => $bank ? 'accepted' : 'nullable',
        ]);

        $member = $request->user()?->member;
        $amount = round((float) $validated['amount'], 2);

        if ($bank) {
            try {
                $bankResult = $processor === 'stripe'
                    ? app(StripeAch::class)->confirmedIntent($validated['payment_intent_id'], $amount, ['kind' => 'gift', 'campaign_id' => $campaign->id])
                    : app(AuthorizeNetEcheck::class)->charge($amount, [
                        'name' => $validated['account_name'],
                        'routing_number' => $validated['routing_number'],
                        'account_number' => $validated['account_number'],
                        'account_type' => $validated['account_type'],
                    ], $campaign->name.' gift');
            } catch (BankPaymentException $e) {
                return back()->with('error', 'Your bank payment did not go through: '.$e->getMessage());
            }

            $result = ['success' => true, 'transaction_id' => $bankResult['transaction_id']];
        } else {
            $result = $payments->processPayment($amount, array_filter([
                'description' => $campaign->name.' gift',
                'member_id' => $member?->id,
                'payment_method_id' => $validated['payment_method_id'] ?? null,
                'card_number' => $validated['card_number'] ?? null,
                'expiration_date' => $validated['expiration_date'] ?? null,
                'cvv' => $validated['cvv'] ?? null,
            ]));
        }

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

        $attributes = [
            'campaign_id' => $campaign->id,
            'member_id' => $member?->id,
            'donor_id' => $donorId,
            'amount' => $amount,
            'received_on' => now()->toDateString(),
            'method' => 'online',
            'dedication_type' => $type,
            'dedication_name' => $type === 'none' ? null : ($validated['dedication_name'] ?? null),
            'is_anonymous' => (bool) ($validated['is_anonymous'] ?? false),
        ];

        if ($bank) {
            // Counted, and receipted, once the bank settles it (BankSettlement::settleGift).
            $gift = app(BankPayments::class)->recordGift($attributes, $bankResult);
        } else {
            $gift = Gift::create($attributes + ['reference' => $result['transaction_id'] ?? null]);

            // The receipt goes out right away; if email fails, the gift stays on the "not yet thanked" list.
            try {
                $outreach->sendThankYous([$gift]);
            } catch (\App\Services\Fundraising\EmailNotConfiguredException) {
                // Staff will see it on the not-yet-thanked list.
            }
        }

        return redirect()->route('give.show', $slug)->with('gift_thanks', [
            'amount' => $amount,
            'first_name' => $validated['first_name'],
            'email' => $gift->giver_email,
            'pending' => $gift->settlement_status === Gift::SETTLEMENT_PENDING,
            'verification_url' => $bankResult['details']['verification_url'] ?? null,
        ]);
    }

    /**
     * Start a Stripe bank (ACH) gift: the page links the donor's bank with Stripe and confirms in the browser,
     * then posts the intent back to store().
     */
    public function bankIntent(Request $request, string $slug, StripeAch $stripe): JsonResponse
    {
        $campaign = $this->publicCampaign($slug);

        abort_unless($campaign->isAcceptingGifts(), 422, 'This campaign is not accepting gifts right now.');
        abort_unless(BankPayments::enabled() && PaymentService::activeProcessor() === 'stripe', 403, 'Bank payments are not available.');

        $validated = $request->validate(['amount' => 'required|numeric|min:1|max:100000']);

        return response()->json($stripe->createIntent(
            round((float) $validated['amount'], 2),
            ['kind' => 'gift', 'campaign_id' => $campaign->id],
            $campaign->name.' gift',
        ));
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
