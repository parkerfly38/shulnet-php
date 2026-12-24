<?php

namespace App\Services\GLBatches;

use App\Models\ChartOfAccount;
use App\Models\Gift;
use App\Models\Invoice;

/**
 * Turns an amount of money into balanced lines: the deposit account on one side, income on the other.
 * Works in cents. Positive is a debit, negative a credit, and every set of lines adds up to zero.
 */
class EntryLines
{
    public function __construct(private readonly BatchAccounts $accounts) {}

    /**
     * Money on an invoice, shared over its lines in proportion to their totals. Whatever the lines don't
     * explain (tax, or an invoice of zero) goes to the account for unassigned income.
     */
    public function forInvoice(Invoice $invoice, int $cents, string $method): array
    {
        $shares = $invoice->items
            ->map(fn ($item) => [$item->gl_account_id, (string) $item->description, self::cents($item->total)])->all();
        $total = self::cents($invoice->total);
        $rest = $total - array_sum(array_column($shares, 2));

        if ($rest !== 0) {
            $shares[] = [null, $rest === self::cents($invoice->tax_amount) ? 'Tax' : 'Not on an invoice line', $rest];
        }
        if ($total <= 0) {
            [$shares, $total] = [[[null, 'Not on an invoice line', 1]], 1];
        }

        $lines = [$this->deposit($method, $cents)];
        $reached = $given = 0;

        foreach ($shares as [$accountId, $description, $weight]) {
            // Rounding the running total, not each share, so the shares always add up to the amount.
            $reached += $weight;
            $share = (int) round($cents * $reached / $total) - $given;
            $given += $share;

            if ($share !== 0) {
                $lines[] = $this->line($this->accounts->income($accountId), $description, -$share);
            }
        }

        return $lines;
    }

    public function forGift(Gift $gift, int $cents, string $method): array
    {
        return [
            $this->deposit($method, $cents),
            $this->line($this->accounts->income($gift->campaign?->gl_account_id), 'Gift: '.$gift->campaign?->name, -$cents),
        ];
    }

    /** The same lines the other way round. */
    public static function opposite(array $lines): array
    {
        return array_map(fn (array $line) => ['cents' => -$line['cents']] + $line, $lines);
    }

    public static function cents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function deposit(string $method, int $cents): array
    {
        return $this->line($this->accounts->deposit($method), 'Money received', $cents);
    }

    private function line(?ChartOfAccount $account, string $description, int $cents): array
    {
        return [
            'account_id' => $account?->id,
            'code' => $account->account_code ?? '',
            'name' => $account->account_name ?? '',
            'description' => $description,
            'cents' => $cents,
        ];
    }
}
