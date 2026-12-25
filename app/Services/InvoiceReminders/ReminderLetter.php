<?php

namespace App\Services\InvoiceReminders;

use App\Mail\InvoiceReminderMail;
use App\Models\Invoice;
use App\Models\PdfTemplate;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Words a reminder. The body is the "Invoice Reminder Email" template under PDF Templates, or the bundled
 * default when that is missing or inactive.
 */
class ReminderLetter
{
    public const SLUG = 'invoice-reminder';

    public function __construct(private readonly SettingsService $settings) {}

    public static function defaultHtml(): string
    {
        return file_get_contents(resource_path('views/invoices/templates/reminder.html'));
    }

    public static function availableFields(): array
    {
        $field = fn (string $name, string $label) => ['name' => $name, 'label' => $label, 'type' => 'text', 'description' => $label, 'required' => false];

        return [
            $field('organization_name', 'Synagogue name from Settings'),
            $field('full_name', 'Member full name'),
            $field('first_name', 'Member first name'),
            $field('invoice_number', 'Invoice number'),
            $field('invoice_description', 'What the invoice is for'),
            $field('invoice_total', 'Invoice total'),
            $field('amount_paid', 'Paid so far, if any'),
            $field('pending_amount', 'Bank payments still clearing, if any'),
            $field('balance_due', 'Amount still to pay'),
            $field('due_date', 'Due date'),
            $field('due_status', 'For example "due January 5", "due today" or "30 days overdue"'),
            $field('upcoming', 'Set when the invoice is not overdue'),
            $field('days_overdue', 'Days past the due date, if any'),
            $field('pay_url', 'Pay-now link, for members with a portal login'),
        ];
    }

    public function mail(Invoice $invoice, CarbonImmutable $today): InvoiceReminderMail
    {
        $fields = $this->fields($invoice, $today);
        $template = PdfTemplate::where('slug', self::SLUG)->where('is_active', true)->first()
            ?? new PdfTemplate(['html_content' => self::defaultHtml()]);

        return new InvoiceReminderMail(
            // A subject is plain text, so its values aren't escaped.
            Str::squish((new PdfTemplate(['html_content' => ReminderPolicy::subject()]))->renderWithFields($fields)),
            $template->renderWithFields(array_map(fn (string $v) => e($v), $fields)),
        );
    }

    /** The same news in one line, for a text message. */
    public function text(Invoice $invoice, CarbonImmutable $today): string
    {
        $fields = $this->fields($invoice, $today);

        return "Invoice {$fields['invoice_number']} for {$fields['balance_due']} is {$fields['due_status']}."
            .($fields['pay_url'] ? " Pay: {$fields['pay_url']}" : '');
    }

    /** @return array<string, string> */
    private function fields(Invoice $invoice, CarbonImmutable $today): array
    {
        $member = $invoice->member;
        $due = CarbonImmutable::parse($invoice->due_date->toDateString());
        $overdue = (int) $due->diffInDays($today);
        $pending = $invoice->pendingAmount();

        return [
            'organization_name' => $this->settings->organizationName(),
            'full_name' => trim($member->first_name.' '.$member->last_name),
            'first_name' => (string) $member->first_name,
            'invoice_number' => (string) $invoice->invoice_number,
            'invoice_description' => Str::limit($invoice->items->pluck('description')->implode(', '), 200),
            'invoice_total' => $this->money((float) $invoice->total),
            'amount_paid' => (float) $invoice->amount_paid > 0 ? $this->money((float) $invoice->amount_paid) : '',
            'pending_amount' => $pending > 0 ? $this->money($pending) : '',
            'balance_due' => $this->money($invoice->payableBalance()),
            'due_date' => $due->format('F j, Y'),
            'due_status' => match (true) {
                $overdue > 0 => $overdue.' '.Str::plural('day', $overdue).' overdue',
                $overdue === 0 => 'due today',
                default => 'due '.$due->format('F j'),
            },
            'upcoming' => $overdue <= 0 ? '1' : '',
            'days_overdue' => $overdue > 0 ? (string) $overdue : '',
            'pay_url' => $member->user_id ? url("/member/invoices/{$invoice->id}/pay") : '',
        ];
    }

    private function money(float $amount): string
    {
        return Number::currency($amount, in: $this->settings->getCurrency());
    }
}
