<?php

namespace App\Services\Migration\Importers;

use App\Models\ChartOfAccount;
use App\Models\Invoice;
use App\Services\Migration\Contracts\EntityImporter;
use App\Services\Migration\ImportContext;
use App\Services\Migration\RowException;
use App\Services\Migration\Values;

/**
 * Charges (dues, fees, purchases): each becomes an open invoice with one line on the GL account its charge
 * type is mapped to. Payments are imported separately and paid against these invoices.
 */
class ChargesImporter implements EntityImporter
{
    public function key(): string
    {
        return 'charges';
    }

    public function label(): string
    {
        return 'Charges';
    }

    public function description(): string
    {
        return 'Import after people, and before payments. Each charge becomes an invoice.';
    }

    public function fields(): array
    {
        return [
            'source_id' => ['label' => 'Charge ID', 'required' => true],
            'person_id' => ['label' => 'Person ID'],
            'account_id' => ['label' => 'Account ID'],
            'date' => ['label' => 'Charge date', 'required' => true],
            'due_date' => ['label' => 'Due date'],
            'charge_type' => ['label' => 'Charge type', 'help' => 'Mapped to a GL account below.'],
            'description' => ['label' => 'Description'],
            'amount' => ['label' => 'Amount', 'required' => true],
        ];
    }

    public function valueMaps(): array
    {
        return [
            'charge_type' => [
                'label' => 'GL account',
                'options' => ChartOfAccount::active()->orderBy('account_code')->get()
                    ->map(fn (ChartOfAccount $a) => ['value' => (string) $a->id, 'label' => $a->account_code.' - '.$a->account_name])
                    ->values()->all(),
            ],
        ];
    }

    public function import(array $row, ImportContext $context): string
    {
        $sourceId = ImportContext::sourceId($row);

        if ($context->imported('charges', $sourceId)) {
            return self::SKIPPED;
        }

        $member = $context->member($row);
        $date = Values::date($row['date'] ?? null) ?? throw new RowException('The charge date is required.');
        $amount = Values::money($row['amount'] ?? null) ?? throw new RowException('The amount is required.');

        if ($amount <= 0) {
            throw new RowException('Charges must be more than zero. Import credits and refunds as payments.');
        }

        $type = Values::text($row['charge_type'] ?? null);
        $glAccountId = $context->mapValue('charge_type', $type);

        $invoice = Invoice::create([
            'member_id' => $member->id,
            'invoice_number' => Invoice::generateInvoiceNumber(),
            'invoice_date' => $date,
            'due_date' => Values::date($row['due_date'] ?? null) ?? $date,
            'status' => 'open',
            'subtotal' => $amount,
            'tax_amount' => 0,
            'total' => $amount,
            'amount_paid' => 0,
            'notes' => "Imported from {$context->source} (charge {$sourceId})",
        ]);

        $invoice->items()->create([
            'description' => Values::text($row['description'] ?? null) ?? $type ?? 'Imported charge',
            'gl_account_id' => $glAccountId,
            'quantity' => 1,
            'unit_price' => $amount,
            'total' => $amount,
            'amount_paid' => 0,
            'sort_order' => 0,
        ]);

        $context->remember('charges', $sourceId, $invoice);

        return self::CREATED;
    }
}
