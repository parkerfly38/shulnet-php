<?php

namespace App\Services\Migration\Importers;

use App\Models\FundraisingCampaign;
use App\Services\Fundraising\PledgeService;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;

/**
 * Pledges to a fundraising campaign. They are created the way the office creates them, so each gets an open
 * invoice; payments imported against the pledge ID then pay that invoice and record campaign gifts.
 */
class PledgesImporter implements EntityImporter
{
    public function __construct(private readonly PledgeService $pledges) {}

    public function key(): string
    {
        return 'pledges';
    }

    public function label(): string
    {
        return 'Pledges';
    }

    public function description(): string
    {
        return 'Import after people, and before payments. Create the fundraising campaigns first.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Pledge ID', 'required' => true],
            'person_id' => ['label' => 'Person ID'],
            'account_id' => ['label' => 'Account ID'],
            'campaign' => ['label' => 'Campaign / fund', 'required' => true, 'help' => 'Mapped to a fundraising campaign below.'],
            'amount' => ['label' => 'Pledge amount', 'required' => true],
            'pledged_on' => ['label' => 'Pledge date', 'required' => true],
            'due_on' => ['label' => 'Due date'],
            'notes' => ['label' => 'Notes'],
        ];
    }

    public function valueMaps(): array
    {
        return [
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

        if ($context->imported('pledges', $sourceId)) {
            return self::SKIPPED;
        }

        $member = $context->member($row);
        $campaignValue = Values::text($row['campaign'] ?? null) ?? throw new RowException('The campaign is required.');
        $campaign = FundraisingCampaign::find($context->mapValue('campaign', $campaignValue))
            ?? throw new RowException("Campaign \"{$campaignValue}\" is not mapped to a fundraising campaign.");

        $amount = Values::money($row['amount'] ?? null) ?? throw new RowException('The pledge amount is required.');
        if ($amount <= 0) {
            throw new RowException('The pledge amount must be more than zero.');
        }

        $pledgedOn = Values::date($row['pledged_on'] ?? null) ?? throw new RowException('The pledge date is required.');

        $pledge = $this->pledges->createPledge($campaign, [
            'member_id' => $member->id,
            'amount' => $amount,
            'pledged_on' => $pledgedOn,
            'schedule' => 'one_time',
            'installments' => 1,
            'first_due_on' => Values::date($row['due_on'] ?? null) ?? $pledgedOn,
            'notes' => Values::text($row['notes'] ?? null),
        ]);

        $context->remember('pledges', $sourceId, $pledge);

        return self::CREATED;
    }
}
