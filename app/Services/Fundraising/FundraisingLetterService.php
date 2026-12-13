<?php

namespace App\Services\Fundraising;

use App\Models\Donor;
use App\Models\FundraisingCampaign;
use App\Models\Gift;
use App\Models\Member;
use App\Models\PdfTemplate;
use App\Models\Pledge;
use App\Services\SettingsService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/**
 * Thank-you letters, pledge reminders and year-end tax receipts. Each uses an editable PDF template
 * (Settings → PDF Templates) and falls back to the bundled default, so emails and printouts match.
 */
class FundraisingLetterService
{
    public const THANK_YOU = 'fundraising-thank-you';

    public const REMINDER = 'fundraising-pledge-reminder';

    public const TAX_RECEIPT = 'fundraising-tax-receipt';

    public const TEMPLATES = [
        self::THANK_YOU => ['name' => 'Fundraising Thank-You Letter', 'file' => 'thank-you-letter.html', 'description' => 'Sent or printed after a campaign gift.'],
        self::REMINDER => ['name' => 'Pledge Reminder Letter', 'file' => 'pledge-reminder.html', 'description' => 'Reminds a donor what remains on a campaign pledge.'],
        self::TAX_RECEIPT => ['name' => 'Year-End Tax Receipt', 'file' => 'tax-receipt.html', 'description' => 'Lists every gift a donor made in a calendar year, across all campaigns. {{gift_table}} is the table of gifts.'],
    ];

    public function __construct(protected SettingsService $settings) {}

    public static function defaultHtml(string $slug): string
    {
        return file_get_contents(resource_path('views/fundraising/templates/'.self::TEMPLATES[$slug]['file']));
    }

    public static function availableFields(string $slug): array
    {
        $field = fn (string $name, string $label) => ['name' => $name, 'label' => $label, 'type' => 'text', 'description' => $label, 'required' => false];

        $common = [
            $field('organization_name', 'Synagogue name from Settings'),
            $field('letter_date', "Today's date"),
            $field('donor_full_name', 'Donor full name'),
            $field('donor_first_name', 'Donor first name'),
            $field('donor_address_line_1', 'Address line 1'),
            $field('donor_address_line_2', 'Address line 2'),
            $field('donor_city_state_zip', 'City, state and ZIP'),
        ];

        return array_merge($common, match ($slug) {
            self::THANK_YOU => [
                $field('campaign_name', 'Campaign name'),
                $field('gift_amount', 'Gift amount'),
                $field('gift_date', 'Date received'),
                $field('pledge_amount', 'Pledge total, when the gift paid a pledge'),
                $field('pledge_balance', 'What remains on the pledge'),
                $field('gift_level', 'Giving level reached'),
                $field('dedication', 'In honor of / in memory of'),
                $field('thank_you_message', 'The campaign thank-you message'),
                $field('benefit_value', 'Value of goods or services received, if any'),
                $field('deductible_amount', 'Deductible amount'),
                $field('no_benefit', 'Set when nothing was received in return'),
            ],
            self::REMINDER => [
                $field('campaign_name', 'Campaign name'),
                $field('pledge_amount', 'Pledge total'),
                $field('amount_paid', 'Paid so far'),
                $field('balance_due', 'Remaining balance'),
                $field('amount_overdue', 'Amount due now'),
                $field('next_due_date', 'Next installment due date'),
                $field('pay_url', 'Member portal link'),
            ],
            default => [
                $field('tax_year', 'Calendar year'),
                $field('gift_table', 'Table of gifts (HTML)'),
                $field('total_amount', 'Total given'),
                $field('total_benefit', 'Total goods or services received'),
                $field('total_deductible', 'Total deductible'),
                $field('no_benefit', 'Set when nothing was received in return'),
            ],
        });
    }

    public function thankYouHtml(Gift $gift): string
    {
        $gift->loadMissing(['campaign.giftLevels', 'pledge', 'member', 'donor']);
        $campaign = $gift->campaign;
        $pledge = $gift->pledge?->loadSum('gifts', 'amount');
        $committed = $pledge ? (float) $pledge->amount : (float) $gift->amount;

        return $this->render(self::THANK_YOU, $this->giverFields($gift->member, $gift->donor) + [
            'campaign_name' => $campaign->name,
            'gift_amount' => $this->money($gift->amount),
            'gift_date' => $gift->received_on->format('F j, Y'),
            'pledge_amount' => $pledge ? $this->money($pledge->amount) : '',
            'pledge_balance' => $pledge ? $this->money($pledge->balance) : '',
            'gift_level' => $campaign->levelFor($committed)?->name ?? '',
            'dedication' => $gift->dedication_text ?? '',
            'thank_you_message' => $campaign->thank_you_message ?? '',
            'benefit_value' => (float) $gift->benefit_value > 0 ? $this->money($gift->benefit_value) : '',
            'deductible_amount' => $this->money($gift->deductible_amount),
            'no_benefit' => (float) $gift->benefit_value > 0 ? '' : '1',
        ]);
    }

    public function reminderHtml(Pledge $pledge, array $aging = []): string
    {
        $pledge->loadMissing(['campaign', 'member', 'donor'])->loadSum('gifts', 'amount');

        $paid = $pledge->paid_amount;
        $next = collect($pledge->installmentPlan())
            ->reduce(function ($carry, $installment) use (&$paid) {
                if ($carry) {
                    return $carry;
                }
                $paid -= $installment['amount'];

                return $paid < 0 && ! $installment['due_on']->isPast() ? $installment['due_on'] : null;
            });

        return $this->render(self::REMINDER, $this->giverFields($pledge->member, $pledge->donor) + [
            'campaign_name' => $pledge->campaign->name,
            'pledge_amount' => $this->money($pledge->amount),
            'amount_paid' => $this->money($pledge->paid_amount),
            'balance_due' => $this->money($pledge->balance),
            'amount_overdue' => ($aging['overdue'] ?? 0) > 0 ? $this->money($aging['overdue']) : '',
            'next_due_date' => $next?->format('F j, Y') ?? '',
            'pay_url' => $pledge->member_id ? url('/member/pledges') : '',
        ]);
    }

    /**
     * @param  Collection<int, Gift>  $gifts  one giver's gifts for the year
     */
    public function taxReceiptHtml(Collection $gifts, int $year): string
    {
        $first = $gifts->first();
        $total = (float) $gifts->sum('amount');
        $benefit = (float) $gifts->sum('benefit_value');

        $rows = $gifts->map(fn (Gift $g) => '<tr><td>'.e($g->received_on->format('M j, Y')).'</td><td>'.e($g->campaign->name)
            .'</td><td>'.e(str_replace('_', ' ', ucfirst($g->method))).'</td><td class="amount">'.e($this->money($g->amount)).'</td></tr>')->implode('');

        $table = '<table><thead><tr><th>Date</th><th>Campaign</th><th>Method</th><th class="amount">Amount</th></tr></thead><tbody>'
            .$rows.'</tbody><tfoot><tr><td colspan="3">Total</td><td class="amount">'.e($this->money($total)).'</td></tr></tfoot></table>';

        $fields = $this->giverFields($first->member, $first->donor) + [
            'tax_year' => (string) $year,
            'total_amount' => $this->money($total),
            'total_benefit' => $benefit > 0 ? $this->money($benefit) : '',
            'total_deductible' => $this->money(max(0, $total - $benefit)),
            'no_benefit' => $benefit > 0 ? '' : '1',
        ];

        return $this->render(self::TAX_RECEIPT, $fields, ['gift_table' => $table]);
    }

    /** One PDF from several letters, each on its own page. */
    public function pdf(array $htmlPages): \Barryvdh\DomPDF\PDF
    {
        $html = '<html><head><meta charset="utf-8"><style>@page { margin: 0.7in; } .page-break { page-break-after: always; }</style></head><body>'
            .implode('<div class="page-break"></div>', $htmlPages)
            .'</body></html>';

        return Pdf::loadHTML($html);
    }

    /**
     * @param  array<string, string>  $fields  plain text, escaped here
     * @param  array<string, string>  $rawFields  already-safe HTML
     */
    private function render(string $slug, array $fields, array $rawFields = []): string
    {
        $template = PdfTemplate::where('slug', $slug)->where('is_active', true)->first()
            ?? new PdfTemplate(['html_content' => self::defaultHtml($slug)]);

        $fields = ['organization_name' => $this->settings->organizationName(), 'letter_date' => now()->format('F j, Y')] + $fields;

        return $template->renderWithFields(array_map(fn ($v) => e((string) $v), $fields) + $rawFields);
    }

    private function giverFields(?Member $member, ?Donor $donor): array
    {
        $person = $member ?? $donor;
        $cityState = trim(collect([$person?->city, $person?->state])->filter()->implode(', '));

        return [
            'donor_full_name' => trim(($person?->first_name ?? '').' '.($person?->last_name ?? '')) ?: 'Friend',
            'donor_first_name' => $person?->first_name ?: 'Friend',
            'donor_address_line_1' => $person?->address_line_1 ?? '',
            'donor_address_line_2' => $person?->address_line_2 ?? '',
            'donor_city_state_zip' => trim($cityState.($person?->zip ? ' '.$person->zip : '')),
        ];
    }

    private function money($amount): string
    {
        return Number::currency((float) $amount, in: $this->settings->getCurrency());
    }
}
