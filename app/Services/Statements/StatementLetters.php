<?php

namespace App\Services\Statements;

use App\Models\Donor;
use App\Models\Member;
use App\Models\PdfTemplate;
use App\Services\SettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Number;

/**
 * Turns statement figures into pages. Each kind uses an editable PDF template (Settings → PDF Templates) and
 * falls back to the bundled default when that template is missing or inactive.
 */
class StatementLetters
{
    public const ACCOUNT = 'account-statement';

    public const TAX = 'tax-statement';

    public const TEMPLATES = [
        self::ACCOUNT => ['name' => 'Account Statement', 'file' => 'account-statement.html', 'description' => 'A member\'s charges, payments and balance over a period. {{activity_table}} and {{aging_table}} are tables.'],
        self::TAX => ['name' => 'Year-End Tax Statement', 'file' => 'tax-statement.html', 'description' => 'Every deductible contribution a person made in a calendar year, with other payments listed apart. {{contribution_table}} and {{other_payments_table}} are tables.'],
    ];

    public function __construct(private SettingsService $settings) {}

    public static function defaultHtml(string $slug): string
    {
        return file_get_contents(resource_path('views/statements/templates/'.self::TEMPLATES[$slug]['file']));
    }

    public static function availableFields(string $slug): array
    {
        $field = fn (string $name, string $label) => ['name' => $name, 'label' => $label, 'type' => 'text', 'description' => $label, 'required' => false];

        $common = [
            $field('organization_name', 'Synagogue name from Settings'),
            $field('statement_date', "Today's date"),
            $field('full_name', 'Recipient full name'),
            $field('first_name', 'Recipient first name'),
            $field('address_line_1', 'Address line 1'),
            $field('address_line_2', 'Address line 2'),
            $field('city_state_zip', 'City, state and ZIP'),
        ];

        return array_merge($common, $slug === self::ACCOUNT ? [
            $field('period_start', 'First day of the period'),
            $field('period_end', 'Last day of the period'),
            $field('opening_balance', 'Balance before the period'),
            $field('total_charges', 'Charges in the period'),
            $field('total_payments', 'Payments in the period, less refunds'),
            $field('closing_balance', 'Balance at the end of the period'),
            $field('amount_overdue', 'Past due at the end of the period, if any'),
            $field('credit_balance', 'Money on account that is not owed on any invoice, if any'),
            $field('pending_amount', 'Bank payments still clearing, if any'),
            $field('activity_table', 'Table of charges and payments (HTML)'),
            $field('aging_table', 'Table of what is owed by age (HTML)'),
        ] : [
            $field('tax_year', 'Calendar year'),
            $field('contribution_table', 'Table of contributions (HTML)'),
            $field('total_contributions', 'Total contributions'),
            $field('total_benefit', 'Value of goods or services received, if any'),
            $field('total_deductible', 'Total deductible'),
            $field('no_benefit', 'Set when nothing was received in return'),
            $field('other_payments_table', 'Table of payments that are not contributions, if any (HTML)'),
            $field('total_other_payments', 'Total of those payments, if any'),
        ]);
    }

    /** @param  array  $s  one statement from AccountStatements */
    public function accountHtml(array $s): string
    {
        $rows = [['', 'Opening balance', '', '', $this->money($s['opening'])]];
        foreach ($s['lines'] as $line) {
            $rows[] = [
                $this->day($line['date']), $line['description'],
                $line['charge'] != 0 ? $this->money($line['charge']) : '',
                $line['payment'] != 0 ? $this->money($line['payment']) : '',
                $this->money($line['balance']),
            ];
        }

        $aging = array_map(fn (float $v) => $this->money($v), array_values($s['aging']));
        $headings = ['Not yet due', '1-30 days', '31-60 days', '61-90 days', 'Over 90 days'];
        if ($s['credit'] > 0) {
            $headings[] = 'Credit';
            $aging[] = $this->money(-$s['credit']);
        }

        return $this->render(self::ACCOUNT, $s['member'], [
            'period_start' => $s['from']->format('F j, Y'),
            'period_end' => $s['to']->format('F j, Y'),
            'opening_balance' => $this->money($s['opening']),
            'total_charges' => $this->money($s['charges']),
            'total_payments' => $this->money($s['payments']),
            'closing_balance' => $this->money($s['closing']),
            'amount_overdue' => $s['overdue'] > 0 ? $this->money($s['overdue']) : '',
            'credit_balance' => $s['credit'] > 0 ? $this->money($s['credit']) : '',
            'pending_amount' => $s['pending'] > 0 ? $this->money($s['pending']) : '',
        ], [
            'activity_table' => $this->table(['Date', 'Description', 'Charges', 'Payments', 'Balance'], $rows,
                ['', 'Closing balance', $this->money($s['charges']), $this->money($s['payments']), $this->money($s['closing'])], 2),
            'aging_table' => $this->table($headings, [$aging], null, 0),
        ]);
    }

    /** @param  array  $s  one statement from TaxStatements */
    public function taxHtml(array $s): string
    {
        $benefit = $s['benefit'] > 0;

        $contributions = array_map(fn (array $r) => [
            $this->day($r['date']), $r['description'], $this->money($r['amount']),
            ...($benefit ? [$r['benefit'] > 0 ? $this->money($r['benefit']) : '', $this->money($r['deductible'])] : []),
        ], $s['contributions']);

        return $this->render(self::TAX, $s['person'], [
            'tax_year' => (string) $s['year'],
            'total_contributions' => $this->money($s['given']),
            'total_benefit' => $benefit ? $this->money($s['benefit']) : '',
            'total_deductible' => $this->money($s['deductible']),
            'no_benefit' => $benefit ? '' : '1',
            'total_other_payments' => $s['other'] ? $this->money($s['other_total']) : '',
        ], [
            'contribution_table' => $this->table(
                ['Date', 'Contribution', 'Amount', ...($benefit ? ['Value received', 'Deductible'] : [])], $contributions,
                ['', 'Total', $this->money($s['given']), ...($benefit ? [$this->money($s['benefit']), $this->money($s['deductible'])] : [])], 2),
            'other_payments_table' => $s['other'] ? $this->table(['Date', 'Payment', 'Amount'],
                array_map(fn (array $r) => [$this->day($r['date']), $r['description'], $this->money($r['amount'])], $s['other']),
                ['', 'Total', $this->money($s['other_total'])], 2) : '',
        ]);
    }

    /**
     * One PDF from several statements, each starting on its own page.
     *
     * @param  list<string>  $pages
     */
    public function pdf(array $pages): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadHTML('<html><head><meta charset="utf-8"><style>@page { margin: 0.7in; } .page-break { page-break-after: always; }</style></head><body>'
            .implode('<div class="page-break"></div>', $pages).'</body></html>')->setPaper('letter');
    }

    /** @param  int  $textColumns  how many columns, from the left, are text; the rest are amounts */
    private function table(array $headings, array $rows, ?array $totals, int $textColumns): string
    {
        $row = fn (array $cells, string $tag) => '<tr>'.collect($cells)->values()
            ->map(fn ($cell, $i) => "<{$tag}".($i >= $textColumns ? ' class="amount"' : '').'>'.e($cell)."</{$tag}>")->implode('').'</tr>';

        return '<table><thead>'.$row($headings, 'th').'</thead><tbody>'
            .implode('', array_map(fn (array $r) => $row($r, 'td'), $rows)).'</tbody>'
            .($totals ? '<tfoot>'.$row($totals, 'td').'</tfoot>' : '').'</table>';
    }

    /**
     * @param  array<string, string>  $fields  plain text, escaped here
     * @param  array<string, string>  $tables  already-safe HTML
     */
    private function render(string $slug, Member|Donor $person, array $fields, array $tables): string
    {
        $template = PdfTemplate::where('slug', $slug)->where('is_active', true)->first()
            ?? new PdfTemplate(['html_content' => self::defaultHtml($slug)]);

        $cityState = implode(', ', array_filter([$person->city, $person->state]));

        $fields += [
            'organization_name' => $this->settings->organizationName(),
            'statement_date' => PaymentRecords::today()->format('F j, Y'),
            'full_name' => trim($person->first_name.' '.$person->last_name),
            'first_name' => (string) $person->first_name,
            'address_line_1' => (string) $person->address_line_1,
            'address_line_2' => (string) $person->address_line_2,
            'city_state_zip' => trim($cityState.' '.$person->zip),
        ];

        return $template->renderWithFields(array_map(fn ($v) => e($v), $fields) + $tables);
    }

    private function day(CarbonImmutable $date): string
    {
        return $date->format('M j, Y');
    }

    private function money(float $amount): string
    {
        return Number::currency($amount, in: $this->settings->getCurrency());
    }
}
