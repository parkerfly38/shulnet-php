<?php

namespace App\Http\Controllers\Member;

use App\Exceptions\BasketException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PurimBasketController as OfficeController;
use App\Models\BasketCampaign;
use App\Models\BasketGift;
use App\Models\BasketOrder;
use App\Models\Member;
use App\Services\MemberDirectory\DirectoryPolicy;
use App\Services\PurimBaskets\BasketOrders;
use App\Services\PurimBaskets\BasketPeople;
use App\Services\PurimBaskets\BasketPrice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Purim baskets in the member portal. Members see their own order, never who is sending to them. */
class PurimBasketController extends Controller
{
    public function __construct(private readonly BasketPeople $people, private readonly BasketOrders $orders) {}

    public function index(Request $request): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return $this->noMember();
        }

        $orders = BasketOrder::where('member_id', $member->id)->get()->keyBy('basket_campaign_id');

        return Inertia::render('member/purim-baskets/index', [
            'campaigns' => BasketCampaign::orderByDesc('closes_on')->orderByDesc('id')->get()
                ->filter(fn (BasketCampaign $campaign) => $campaign->takesOrders() || $orders->has($campaign->id))
                ->map(fn (BasketCampaign $campaign) => $this->summary($campaign) + ['has_order' => $orders->has($campaign->id)])
                ->values(),
        ]);
    }

    public function show(Request $request, BasketCampaign $campaign): Response|RedirectResponse
    {
        if (! $member = $request->user()->member) {
            return $this->noMember();
        }

        $order = $campaign->orders()->with(['gifts.member', 'invoice'])->where('member_id', $member->id)->first();
        abort_unless($campaign->takesOrders() || $order, 404);

        $people = $campaign->takesOrders() ? BasketPeople::names($this->people->shownToMembers($campaign)->whereKeyNot($member->id)) : [];

        return Inertia::render('member/purim-baskets/show', [
            'campaign' => $this->summary($campaign),
            'canOrder' => $campaign->takesOrders() && DirectoryPolicy::isEligible($member),
            // Everyone "send to all" reaches, which can be more people than are listed by name.
            'everyone' => $this->people->recipients($campaign)->whereKeyNot($member->id)->count(),
            'people' => $people,
            'cardName' => mb_substr(BasketPeople::name($member), 0, 60),
            'order' => $order ? $this->order($campaign, $order) : null,
        ]);
    }

    public function store(Request $request, BasketCampaign $campaign): RedirectResponse
    {
        abort_unless($member = $request->user()->member, 403);
        $validated = $request->validate(OfficeController::ORDER_RULES);

        try {
            $this->orders->save($campaign, $member, $validated);
        } catch (BasketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Your order is saved. You can change it until ordering ends, and your invoice comes after that.'));
    }

    public function destroy(Request $request, BasketCampaign $campaign): RedirectResponse
    {
        abort_unless($member = $request->user()->member, 403);
        $order = $campaign->orders()->where('member_id', $member->id)->firstOrFail();

        try {
            $this->orders->delete($order);
        } catch (BasketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Your order is cancelled.'));
    }

    /** @return array<string, mixed> */
    private function order(BasketCampaign $campaign, BasketOrder $order): array
    {
        $people = $order->gifts->sortBy(fn (BasketGift $gift) => mb_strtolower($gift->member->last_name.' '.$gift->member->first_name));
        $person = fn (BasketGift $gift) => ['id' => $gift->member_id, 'name' => BasketPeople::name($gift->member)];

        return $order->only(['card_name', 'send_to_all', 'reciprocate']) + [
            // Not listed for "send to all", since that would name members who asked not to be listed.
            'recipients' => $order->send_to_all ? [] : $people->where('is_returned', false)->map($person)->values(),
            // Named only once the campaign is closed; until then nobody is told who is sending to them.
            'returned' => $people->where('is_returned', true)->map($person)->values(),
            'count' => $order->gifts->count(),
            'total' => $campaign->closed_at ? BasketPrice::total($campaign, $order->gifts->count()) : null,
            'invoice' => $order->invoice?->only(['id', 'invoice_number', 'status']),
        ];
    }

    /** @return array<string, mixed> */
    private function summary(BasketCampaign $campaign): array
    {
        return $campaign->only(['id', 'name', 'description', 'price', 'all_price']) + [
            'closes_on' => $campaign->closes_on->toDateString(),
            'takes_orders' => $campaign->takesOrders(),
            'is_closed' => $campaign->closed_at !== null,
        ];
    }

    private function noMember(): RedirectResponse
    {
        return redirect()->route('dashboard')->with('error', __('No member profile found.'));
    }
}
