<?php

namespace App\Services\PurimBaskets;

use App\Exceptions\BasketException;
use App\Models\BasketCampaign;
use App\Models\BasketOrder;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ends ordering: settles who gets a basket from whom, and sends each sender one invoice for the whole order. */
class CampaignClosing
{
    private const DUE_DAYS = 30;

    public function __construct(private readonly Matching $matching) {}

    /**
     * @return int how many invoices were made
     *
     * @throws BasketException
     */
    public function close(BasketCampaign $campaign): int
    {
        return DB::transaction(function () use ($campaign) {
            $campaign = $this->lock($campaign);
            if ($campaign->closed_at) {
                throw new BasketException(__('This campaign is already closed.'));
            }
            $this->requireAccount($campaign);

            $matches = $this->matching->forCampaign($campaign);
            $orders = $campaign->orders()->with('member')->orderBy('id')->get();
            foreach ($orders as $order) {
                $this->settle($campaign, $order, $matches[$order->id]);
            }

            $campaign->forceFill(['closed_at' => now()])->save();

            return $orders->whereNotNull('invoice_id')->count();
        });
    }

    /** An order the office adds to a closed campaign. The caller holds the campaign's lock. */
    public function closeLateOrder(BasketCampaign $campaign, BasketOrder $order): void
    {
        $this->requireAccount($campaign);
        $this->settle($campaign, $order, $this->matching->forLateOrder($campaign, $order->load('gifts')));
    }

    /**
     * Undo closing, so orders can change again: the invoices are cancelled and returned baskets taken out.
     *
     * @throws BasketException once anyone has paid
     */
    public function reopen(BasketCampaign $campaign): void
    {
        DB::transaction(function () use ($campaign) {
            $campaign = $this->lock($campaign);
            if (! $campaign->closed_at) {
                throw new BasketException(__('This campaign isn\'t closed.'));
            }

            // Locked, so a payment arriving now is either seen here or finds the invoice cancelled.
            $orders = $campaign->orders()->get();
            $invoices = Invoice::whereIn('id', $campaign->orders()->whereNotNull('invoice_id')->select('invoice_id'))->lockForUpdate()->get();
            if ($invoices->contains(fn (Invoice $invoice) => (float) $invoice->amount_paid > 0 || $invoice->pendingAmount() > 0)) {
                throw new BasketException(__('Someone has already paid for their baskets, so this campaign can\'t be reopened. You can still add late orders.'));
            }

            $invoices->each(fn (Invoice $invoice) => $invoice->update(['status' => 'cancelled']));
            foreach ($orders as $order) {
                // "Send to all" is worked out again at the next closing.
                $order->gifts()->when(! $order->send_to_all, fn ($gifts) => $gifts->where('is_returned', true))->delete();
                $order->update(['invoice_id' => null]);
            }

            $campaign->forceFill(['closed_at' => null])->save();
        });
    }

    /** @param  array{chosen: list<int>, returned: list<int>}  $match */
    private function settle(BasketCampaign $campaign, BasketOrder $order, array $match): void
    {
        // Rewritten in full, which also drops anyone who has since left or been left out.
        $order->gifts()->delete();
        $order->addGifts($match['chosen']);
        $order->addGifts($match['returned'], returned: true);

        if ($invoice = $this->invoice($campaign, $order, count($match['chosen']), count($match['returned']))) {
            $order->update(['invoice_id' => $invoice->id]);
        }
    }

    private function invoice(BasketCampaign $campaign, BasketOrder $order, int $chosen, int $returned): ?Invoice
    {
        $people = $chosen + $returned;
        if ($people === 0) {
            return null;
        }

        $today = CarbonImmutable::parse(now(ICalendar::timezone())->toDateString());
        $total = BasketPrice::total($campaign, $people);

        $invoice = new Invoice([
            'member_id' => $order->member_id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'invoice_date' => $today,
            'due_date' => $today->addDays(self::DUE_DAYS),
            'status' => 'open',
            'subtotal' => $total,
            'tax_amount' => 0,
            'total' => $total,
            'amount_paid' => 0,
            'notes' => $campaign->name,
        ]);
        $invoice->invoiceable()->associate($campaign);
        $invoice->save();

        $lines = BasketPrice::isLimited($campaign, $people)
            ? [["{$campaign->name} - baskets to {$people} people", 1, $total]]
            : array_filter([
                ["{$campaign->name} - baskets you chose to send", $chosen, (float) $campaign->price],
                ["{$campaign->name} - baskets sent in return", $returned, (float) $campaign->price],
            ], fn (array $line) => $line[1] > 0);

        foreach (array_values($lines) as $index => [$description, $quantity, $price]) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'description' => $description,
                'gl_account_id' => $campaign->gl_account_id,
                'quantity' => $quantity,
                'unit_price' => $price,
                'total' => round($quantity * $price, 2),
                'sort_order' => $index,
            ]);
        }

        return $invoice;
    }

    private function lock(BasketCampaign $campaign): BasketCampaign
    {
        return BasketCampaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
    }

    /** The account may have been deleted since the campaign was set up. */
    private function requireAccount(BasketCampaign $campaign): void
    {
        if (! $campaign->gl_account_id) {
            throw new BasketException(__('Choose the campaign\'s GL account first.'));
        }
    }
}
