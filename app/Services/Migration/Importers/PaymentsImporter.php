<?php

namespace App\Services\Migration\Importers;

use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Pledge;
use App\Services\Fundraising\PledgeService;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;
use Illuminate\Support\Collection;

/**
 * Money received. Where it goes depends on which reference the row has, first match wins:
 * - pledge ID: pays the pledge's invoice and records a campaign gift;
 * - campaign: a donation, recorded as a campaign gift;
 * - charge ID: pays that charge's invoice;
 * - none: pays the person's open invoices, oldest first.
 * A payment larger than what it can pay is rejected, so imported balances never drift from the source.
 */
class PaymentsImporter implements EntityImporter
{
    public const METHODS = [
        'check' => 'Check',
        'cash' => 'Cash',
        'credit_card' => 'Credit card',
        'ach' => 'Bank transfer (ACH)',
        'wire_transfer' => 'Wire transfer',
        'stock' => 'Stock',
        'other' => 'Other',
    ];

    public function __construct(private readonly PledgeService $pledges) {}

    public function key(): string
    {
        return 'payments';
    }

    public function label(): string
    {
        return 'Payments and donations';
    }

    public function description(): string
    {
        return 'Import last of the financial records: after people, charges and pledges.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Payment ID', 'required' => true],
            'person_id' => ['label' => 'Person ID'],
            'account_id' => ['label' => 'Account ID'],
            'date' => ['label' => 'Date received', 'required' => true],
            'amount' => ['label' => 'Amount', 'required' => true],
            'method' => ['label' => 'Payment method'],
            'reference' => ['label' => 'Check / reference number'],
            'charge_id' => ['label' => 'Charge ID it pays', 'help' => 'Leave unmapped to pay the oldest open charges.'],
            'pledge_id' => ['label' => 'Pledge ID it pays'],
            'campaign' => ['label' => 'Donation campaign / fund', 'help' => 'For donations that are not against a pledge.'],
            'notes' => ['label' => 'Notes'],
        ];
    }

    public function valueMaps(): array
    {
        return [
            'method' => [
                'label' => 'Payment method',
                'options' => collect(self::METHODS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            ],
            'campaign' => [
                'label' => 'Fundraising campaign',
                'options' => FundraisingCampaign::orderBy('name')->get(['id', 'name'])
                    ->map(fn (FundraisingCampaign $c) => ['value' => (string) $c->id, 'label' => $c->name])
                    ->values()->all(),
            ],
        ];
    }

    public function import(array $row, ImportContext $context): string
    {
        $sourceId = ImportContext::sourceId($row);

        if ($context->imported('payments', $sourceId)) {
            return self::SKIPPED;
        }

        $member = $context->member($row);
        $amount = Values::money($row['amount'] ?? null) ?? throw new RowException('The amount is required.');
        if ($amount <= 0) {
            throw new RowException('The payment amount must be more than zero.');
        }

        $payment = [
            'amount' => $amount,
            'date' => Values::date($row['date'] ?? null) ?? throw new RowException('The payment date is required.'),
            'method' => $context->mapValue('method', $row['method'] ?? null) ?? 'other',
            'reference' => Values::text($row['reference'] ?? null),
            'notes' => Values::text($row['notes'] ?? null),
        ];

        $pledgeId = Values::text($row['pledge_id'] ?? null);
        $chargeId = Values::text($row['charge_id'] ?? null);
        $campaignValue = Values::text($row['campaign'] ?? null);

        $model = match (true) {
            $pledgeId !== null => $this->payPledge($pledgeId, $payment, $context),
            $campaignValue !== null => $this->donate($campaignValue, $member->id, $payment, $context),
            $chargeId !== null => $this->payInvoices(collect([$this->charge($chargeId, $context)]), $member->id, $payment, $context),
            default => $this->payInvoices($this->openInvoices($member->id), $member->id, $payment, $context),
        };

        $context->remember('payments', $sourceId, $model);

        return self::CREATED;
    }

    private function payPledge(string $pledgeId, array $payment, ImportContext $context): Gift
    {
        $pledge = $context->find('pledges', $pledgeId);

        if (! $pledge instanceof Pledge) {
            throw new RowException("Unknown pledge ID \"{$pledgeId}\". Import pledges first.");
        }

        if ($pledge->balance < $payment['amount'] - 0.004) {
            throw new RowException("The payment of {$payment['amount']} is more than the pledge's balance of {$pledge->balance}.");
        }

        $this->pledges->recordOfficeGift($pledge->campaign, $this->giftData($payment, $context), $pledge);

        return Gift::where('pledge_id', $pledge->id)->latest('id')->firstOrFail();
    }

    private function donate(string $campaignValue, int $memberId, array $payment, ImportContext $context): Gift
    {
        $campaign = FundraisingCampaign::find($context->mapValue('campaign', $campaignValue))
            ?? throw new RowException("Campaign \"{$campaignValue}\" is not mapped to a fundraising campaign.");

        $this->pledges->recordOfficeGift($campaign, $this->giftData($payment, $context), null, ['member_id' => $memberId]);

        return Gift::where('campaign_id', $campaign->id)->latest('id')->firstOrFail();
    }

    private function charge(string $chargeId, ImportContext $context): Invoice
    {
        $invoice = $context->find('charges', $chargeId);

        return $invoice instanceof Invoice ? $invoice : throw new RowException("Unknown charge ID \"{$chargeId}\". Import charges first.");
    }

    /** @return Collection<int, Invoice> */
    private function openInvoices(int $memberId): Collection
    {
        return Invoice::where('member_id', $memberId)
            ->whereNotIn('status', ['paid', 'cancelled', 'draft'])
            ->orderBy('due_date')->orderBy('invoice_date')->orderBy('id')
            ->get()
            ->filter(fn (Invoice $invoice) => $invoice->balance > 0);
    }

    /** @param  Collection<int, Invoice>  $invoices */
    private function payInvoices(Collection $invoices, int $memberId, array $payment, ImportContext $context): Payment
    {
        $open = round((float) $invoices->sum(fn (Invoice $i) => max(0, $i->balance)), 2);

        if ($open < $payment['amount'] - 0.004) {
            throw new RowException("The payment of {$payment['amount']} is more than the open balance of {$open}. Import the charges it pays first.");
        }

        $remaining = $payment['amount'];
        $first = null;

        foreach ($invoices as $invoice) {
            $applied = round(min($remaining, $invoice->balance), 2);

            if ($applied <= 0) {
                continue;
            }

            $record = Payment::create([
                'invoice_id' => $invoice->id,
                'member_id' => $memberId,
                'amount' => $applied,
                'payment_method' => $payment['method'],
                'transaction_id' => $payment['reference'],
                'status' => 'completed',
                'payment_details' => array_filter(['imported_from' => $context->source, 'note' => $payment['notes']]),
                'paid_at' => $payment['date'],
            ]);

            $invoice->applyPayment($record);
            $first ??= $record;
            $remaining = round($remaining - $applied, 2);

            if ($remaining <= 0) {
                break;
            }
        }

        return $first;
    }

    private function giftData(array $payment, ImportContext $context): array
    {
        return [
            'amount' => $payment['amount'],
            'method' => PledgeService::giftMethod($payment['method']),
            'received_on' => $payment['date'],
            'reference' => $payment['reference'],
            'notes' => $payment['notes'] ?? "Imported from {$context->source}",
        ];
    }
}
