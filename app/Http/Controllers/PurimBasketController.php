<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Exceptions\BasketException;
use App\Models\BasketCampaign;
use App\Models\BasketOrder;
use App\Models\ChartOfAccount;
use App\Models\Member;
use App\Services\PurimBaskets\BasketOrders;
use App\Services\PurimBaskets\BasketPdf;
use App\Services\PurimBaskets\BasketPeople;
use App\Services\PurimBaskets\BasketPrice;
use App\Services\PurimBaskets\CampaignClosing;
use App\Services\PurimBaskets\Matching;
use App\Services\PurimBaskets\SenderLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The office's side of Purim baskets: campaigns, orders taken for members, closing, labels and cards. */
class PurimBasketController extends Controller
{
    /** What an order holds, for members and the office alike. */
    public const ORDER_RULES = [
        'card_name' => 'required|string|max:60',
        'send_to_all' => 'required|boolean',
        'reciprocate' => 'required|boolean',
        'recipient_ids' => 'present|array',
        'recipient_ids.*' => 'integer',
    ];

    public function __construct(
        private readonly BasketPeople $people,
        private readonly BasketOrders $orders,
        private readonly CampaignClosing $closing,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/purim-baskets/index', [
            'campaigns' => BasketCampaign::withCount('orders')->orderByDesc('closes_on')->orderByDesc('id')->get()
                ->map(fn (BasketCampaign $campaign) => $this->summary($campaign) + ['orders_count' => $campaign->orders_count]),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(Request $request): RedirectResponse
    {
        $campaign = BasketCampaign::create($request->validate($this->rules()));

        return redirect()->route('admin.purim-baskets.show', $campaign)->with('success', __('Basket campaign created.'));
    }

    public function edit(BasketCampaign $campaign): Response
    {
        return $this->form($campaign);
    }

    public function update(Request $request, BasketCampaign $campaign): RedirectResponse
    {
        $validated = $request->validate($this->rules());

        // Members ordered at these prices.
        if ($campaign->orders()->exists()) {
            unset($validated['price'], $validated['all_price']);
        }
        $campaign->update($validated);

        return redirect()->route('admin.purim-baskets.show', $campaign)->with('success', __('Basket campaign saved.'));
    }

    public function destroy(BasketCampaign $campaign): RedirectResponse
    {
        if ($campaign->orders()->exists()) {
            return back()->with('error', __('This campaign has orders, so it can\'t be deleted.'));
        }
        $campaign->delete();

        return redirect()->route('admin.purim-baskets.index')->with('success', __('Basket campaign deleted.'));
    }

    public function show(Request $request, BasketCampaign $campaign, Matching $matching): Response
    {
        $orders = $campaign->orders()->with(['member', 'gifts', 'invoice'])->get()
            ->sortBy(fn (BasketOrder $order) => mb_strtolower($order->member->last_name.' '.$order->member->first_name))->values();
        $matches = $campaign->closed_at ? null : $matching->forCampaign($campaign);

        return Inertia::render('admin/purim-baskets/show', [
            'campaign' => $this->summary($campaign) + [
                'description' => $campaign->description,
                'gl_account' => $campaign->glAccount?->formatted_name,
            ],
            'orders' => $orders->map(function (BasketOrder $order) use ($campaign, $matches) {
                $returned = $matches ? count($matches[$order->id]['returned']) : $order->gifts->where('is_returned', true)->count();
                $chosen = $matches ? count($matches[$order->id]['chosen']) : $order->gifts->count() - $returned;

                return $order->only(['id', 'member_id', 'card_name', 'send_to_all', 'reciprocate']) + [
                    'member' => BasketPeople::name($order->member),
                    'recipient_ids' => $order->send_to_all ? [] : $order->gifts->where('is_returned', false)->pluck('member_id')->values(),
                    'chosen' => $chosen,
                    'returned' => $returned,
                    'total' => BasketPrice::total($campaign, $chosen + $returned),
                    'invoice' => $order->invoice?->only(['id', 'invoice_number', 'status']),
                ];
            }),
            'people' => BasketPeople::names($this->people->recipients($campaign)),
            // Someone who gets no basket can still send them.
            'senders' => BasketPeople::names($this->people->recipients(new BasketCampaign)),
            'canSeeInvoices' => $request->user()->hasPermission(Permission::Finance),
        ]);
    }

    /** An order for a member who called the office, or a change to one. */
    public function saveOrder(Request $request, BasketCampaign $campaign): RedirectResponse
    {
        $validated = $request->validate(['member_id' => 'required|integer|exists:members,id'] + self::ORDER_RULES);

        try {
            $order = $this->orders->save($campaign, Member::findOrFail($validated['member_id']), $validated, byOffice: true);
        } catch (BasketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $order->invoice
            ? __('Order saved, with invoice :number.', ['number' => $order->invoice->invoice_number])
            : __('Order saved.'));
    }

    public function destroyOrder(BasketCampaign $campaign, BasketOrder $order): RedirectResponse
    {
        try {
            $this->orders->delete($order, byOffice: true);
        } catch (BasketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Order removed.'));
    }

    public function close(BasketCampaign $campaign): RedirectResponse
    {
        try {
            $count = $this->closing->close($campaign);
        } catch (BasketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Orders are closed. Invoices made: :count.', ['count' => $count]));
    }

    public function reopen(BasketCampaign $campaign): RedirectResponse
    {
        try {
            $this->closing->reopen($campaign);
        } catch (BasketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('Orders can be changed again, and the invoices are cancelled.'));
    }

    public function labels(BasketCampaign $campaign, SenderLists $lists, BasketPdf $pdf): HttpResponse
    {
        abort_unless($campaign->closed_at, 404);

        return $this->pdf($pdf->labels($lists->for($campaign)), "basket-labels-{$campaign->id}.pdf");
    }

    public function cards(BasketCampaign $campaign, SenderLists $lists, BasketPdf $pdf): HttpResponse
    {
        abort_unless($campaign->closed_at, 404);

        return $this->pdf($pdf->cards($campaign, $lists->for($campaign)), "basket-cards-{$campaign->id}.pdf");
    }

    private function pdf(string $content, string $name): HttpResponse
    {
        return response($content, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$name}\""]);
    }

    private function form(?BasketCampaign $campaign): Response
    {
        return Inertia::render('admin/purim-baskets/form', [
            'campaign' => $campaign ? $this->summary($campaign) + $campaign->only(['description', 'greeting', 'gl_account_id']) + ['left_out' => $campaign->left_out ?? []] : null,
            'pricesLocked' => (bool) $campaign?->orders()->exists(),
            'people' => BasketPeople::names($this->people->recipients(new BasketCampaign)),
            'glAccounts' => ChartOfAccount::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $campaign?->gl_account_id))
                ->orderBy('account_code')
                ->get(['id', 'account_code', 'account_name']),
        ]);
    }

    /** @return array<string, mixed> */
    private function summary(BasketCampaign $campaign): array
    {
        return $campaign->only(['id', 'name', 'price', 'all_price', 'is_open']) + [
            'closes_on' => $campaign->closes_on->toDateString(),
            'takes_orders' => $campaign->takesOrders(),
            'is_closed' => $campaign->closed_at !== null,
        ];
    }

    /** @return array<string, string> */
    private function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'greeting' => 'nullable|string|max:100',
            'closes_on' => 'required|date_format:Y-m-d',
            'price' => 'required|numeric|min:0.01|max:99999',
            'all_price' => 'nullable|numeric|gte:price|max:99999999',
            'gl_account_id' => 'required|integer|exists:chart_of_accounts,id',
            'left_out' => 'present|array',
            'left_out.*' => 'integer',
            'is_open' => 'required|boolean',
        ];
    }
}
