<?php

namespace App\Services\InvoiceReminders;

use App\Models\AutopayCharge;
use App\Models\AutopayEnrollment;
use App\Models\EmailRecord;
use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Services\Autopay\Autopay;
use App\Services\Events\ICalendar;
use App\Services\Payments\Vault\SavedMethods;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Works out which reminders are due and sends them. A reminder is written down before it is emailed, and the
 * table allows one row per invoice and step, so no step can go out twice.
 */
class ReminderRunner
{
    /** A step missed because a run didn't happen or the mail server was down is still sent this many days late. */
    private const CATCH_UP_DAYS = 3;

    /** Drafts haven't been issued. Paid and cancelled invoices have nothing to collect. */
    private const OWED = ['open', 'partial', 'overdue'];

    public function __construct(
        private readonly Autopay $autopay,
        private readonly ReminderLetter $letter,
    ) {}

    /**
     * Reminders due on a day, whether or not reminders are turned on. "email" is null when there is no address.
     *
     * @return Collection<int, array{invoice: Invoice, days: int, email: ?string}>
     */
    public function due(?CarbonImmutable $today = null): Collection
    {
        $today ??= Autopay::today();
        $days = ReminderPolicy::days();

        if (! $days) {
            return collect();
        }

        $invoices = Invoice::whereIn('status', self::OWED)->whereColumn('amount_paid', '<', 'total')
            ->where(function (Builder $q) use ($days, $today) {
                foreach ($days as $day) {
                    $q->orWhere(fn (Builder $q) => $q
                        ->whereDate('due_date', '>=', $today->subDays($day + self::CATCH_UP_DAYS)->toDateString())
                        ->whereDate('due_date', '<=', $today->subDays($day)->toDateString()));
                }
            })
            ->whereHas('member', fn (Builder $q) => $q->where('no_invoice_reminders', false)
                ->where(fn (Builder $q) => $q->where('deceased', false)->orWhereNull('deceased')))
            ->with(['member.user', 'items', 'reminders', ...InvoiceKind::WITH])
            ->orderBy('due_date')->orderBy('id')->get();

        $autopaid = $this->leftToAutopay($invoices);

        return $invoices
            ->reject(fn (Invoice $invoice) => $autopaid->has($invoice->id))
            ->filter(fn (Invoice $invoice) => ReminderPolicy::covers(InvoiceKind::of($invoice)) && $invoice->payableBalance() > 0)
            ->map(fn (Invoice $invoice) => [
                'invoice' => $invoice,
                'days' => $this->stepDue($invoice, $days, $today),
                'email' => $invoice->member->email ?: $invoice->member->user?->email,
            ])
            ->filter(fn (array $row) => $row['days'] !== null)
            ->values();
    }

    /**
     * Send today's reminders. Does nothing while reminders are off.
     *
     * @return array{sent: int, no_email: list<string>, failed: list<string>} the lists hold invoice numbers
     */
    public function run(): array
    {
        $result = ['sent' => 0, 'no_email' => [], 'failed' => []];
        $today = Autopay::today();

        foreach (ReminderPolicy::enabled() ? $this->due($today) : [] as ['invoice' => $invoice, 'days' => $days, 'email' => $email]) {
            if (! $email) {
                $result['no_email'][] = $invoice->invoice_number;

                continue;
            }

            // It may have been paid, cancelled or deleted since the run began.
            $current = $invoice->fresh(['member', 'items']);

            if (! $current || ! in_array($current->status, self::OWED, true) || $current->payableBalance() <= 0
                || ! $reminder = $this->claim($current, $days, $email)) {
                continue;
            }

            if ($this->send($reminder, $current, $today)) {
                $result['sent']++;
            } else {
                $result['failed'][] = $invoice->invoice_number;
            }
        }

        return $result;
    }

    /**
     * The step to send, or null. Only the latest step reached counts, so a missed one is dropped once the next
     * is due.
     *
     * @param  list<int>  $days  earliest first
     */
    private function stepDue(Invoice $invoice, array $days, CarbonImmutable $today): ?int
    {
        $due = CarbonImmutable::parse($invoice->due_date->toDateString());
        $step = collect($days)->last(fn (int $day) => $due->addDays($day)->lte($today));

        if ($step === null) {
            return null;
        }

        $date = $due->addDays($step);
        $issued = $invoice->created_at?->copy()->setTimezone(ICalendar::timezone())->toDateString();

        $skip = $date->addDays(self::CATCH_UP_DAYS)->lt($today)
            // A late "due soon" would arrive as an overdue notice the office didn't schedule.
            || ($step < 0 && $due->lt($today))
            // The invoice didn't exist yet, or was only just issued.
            || ($issued && $date->toDateString() <= $issued)
            || $invoice->reminders->contains(fn (InvoiceReminder $r) => $r->days_from_due === $step && $r->status !== InvoiceReminder::FAILED);

        return $skip ? null : $step;
    }

    /**
     * Invoices autopay is about to charge, or is charging. Asking those members to pay could get them to pay twice.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<int, int> keyed by invoice ID
     */
    private function leftToAutopay(Collection $invoices): Collection
    {
        $processing = AutopayCharge::whereIn('invoice_id', $invoices->pluck('id'))->where('status', AutopayCharge::PROCESSING)->pluck('invoice_id');

        $covered = ! SavedMethods::enabled() ? collect() : AutopayEnrollment::active()
            ->whereIn('member_id', $invoices->pluck('member_id')->unique())->get()
            ->flatMap(fn (AutopayEnrollment $enrollment) => $this->autopay->coveredInvoices($enrollment)->pluck('id'));

        return $processing->merge($covered)->flip();
    }

    /** Take a step for this run. Null when another run has it or it has gone out. A failed one can be tried again. */
    private function claim(Invoice $invoice, int $days, string $email): ?InvoiceReminder
    {
        $step = ['invoice_id' => $invoice->id, 'days_from_due' => $days];
        $values = ['email' => $email, 'status' => InvoiceReminder::SENDING, 'error' => null];

        if (InvoiceReminder::where($step)->where('status', InvoiceReminder::FAILED)->update($values)) {
            return InvoiceReminder::where($step)->first();
        }

        try {
            return InvoiceReminder::create($step + $values);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    private function send(InvoiceReminder $reminder, Invoice $invoice, CarbonImmutable $today): bool
    {
        try {
            $mail = $this->letter->mail($invoice, $today);
            Mail::to($reminder->email)->send($mail);
        } catch (\Throwable $e) {
            report($e);
            $reminder->update(['status' => InvoiceReminder::FAILED, 'error' => Str::limit($e->getMessage(), 250, '')]);

            return false;
        }

        $reminder->update(['status' => InvoiceReminder::SENT, 'sent_at' => now()]);

        // Shows under Email Contact History on the member's page.
        EmailRecord::create([
            'member_id' => $invoice->member_id,
            'subject' => Str::limit($mail->subjectLine, 250, ''),
            'from' => config('mail.from.address'),
            'to' => $reminder->email,
            'date_sent' => now(),
        ]);

        return true;
    }
}
