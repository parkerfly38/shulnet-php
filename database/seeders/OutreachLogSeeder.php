<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\InvoiceReminder;
use App\Models\ScheduleEmail;
use App\Models\StatementSend;
use App\Models\Yahrzeit;
use App\Models\YahrzeitReminder;
use App\Services\HebrewCalendarService;
use App\Services\WorshipSchedule\SchedulePolicy;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * The logs of automatic emails: invoice and yahrzeit reminders, statements and the weekly schedule. Every row is
 * already sent or failed. The reminders themselves stay off, so no email goes out because of this.
 */
class OutreachLogSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(HebrewCalendarService $hebrew): void
    {
        $this->invoiceReminders();
        $this->yahrzeitReminders($hebrew);
        $this->statements();
        $this->weeklySchedule();
    }

    private function invoiceReminders(): void
    {
        $invoices = Invoice::with('member')->where('status', 'overdue')->whereHas('member', fn ($member) => $member->whereNotNull('email'))
            ->orderBy('id')->limit(5)->get();

        foreach ($invoices as $index => $invoice) {
            foreach ([-7, 0] as $days) {
                $failed = $index === 1 && $days === 0;
                InvoiceReminder::firstOrCreate(['invoice_id' => $invoice->id, 'days_from_due' => $days], [
                    'email' => $invoice->member->email,
                    'status' => $failed ? InvoiceReminder::FAILED : InvoiceReminder::SENT,
                    'error' => $failed ? 'The mailbox is full.' : null,
                    'sent_at' => $failed ? null : $invoice->due_date->copy()->addDays($days)->setTime(13, 0),
                ]);
            }
        }
    }

    /** For the yahrzeits of the last two months, a week ahead of each. */
    private function yahrzeitReminders(HebrewCalendarService $hebrew): void
    {
        $since = now()->subMonths(2)->toDateString();

        foreach (Yahrzeit::with('members')->whereNotNull('hebrew_day_of_death')->orderBy('id')->get() as $yahrzeit) {
            $observed = $hebrew->getPreviousYahrzeitDate((int) $yahrzeit->hebrew_day_of_death, (string) $yahrzeit->hebrew_month_of_death);
            if (! $observed || $observed < $since) {
                continue;
            }

            foreach ($yahrzeit->members->whereNotNull('email') as $member) {
                YahrzeitReminder::firstOrCreate([
                    'yahrzeit_id' => $yahrzeit->id,
                    'member_id' => $member->id,
                    'hebrew_year' => $hebrew->gregorianToHebrew($observed)['year'],
                    'days_before' => 7,
                ], [
                    'status' => YahrzeitReminder::SENT,
                    'sent_by' => 'email',
                    'sent_at' => CarbonImmutable::parse($observed)->subDays(7)->setTime(13, 0),
                ]);
            }
        }
    }

    private function statements(): void
    {
        if (StatementSend::exists()) {
            return;
        }

        $lastYear = CarbonImmutable::now()->subYear();
        $lastMonth = CarbonImmutable::now()->subMonthNoOverflow();
        $periods = [
            [StatementSend::TYPE_TAX, $lastYear->startOfYear(), $lastYear->endOfYear(), $lastYear->endOfYear()->addDays(20)],
            [StatementSend::TYPE_ACCOUNT, $lastMonth->startOfMonth(), $lastMonth->endOfMonth(), $lastMonth->endOfMonth()->addDay()],
        ];

        foreach ($periods as [$type, $from, $to, $sentAt]) {
            $batch = (string) Str::uuid();
            foreach ($this->demoMembers(5)->whereNotNull('email')->values() as $index => $member) {
                $failed = $index === 3;
                StatementSend::create([
                    'batch' => $batch,
                    'type' => $type,
                    'member_id' => $member->id,
                    'email' => $member->email,
                    'period_start' => $from->toDateString(),
                    'period_end' => $to->toDateString(),
                    'status' => $failed ? StatementSend::FAILED : StatementSend::SENT,
                    'error' => $failed ? 'The address was rejected.' : null,
                    'sent_by' => $this->admin()->id,
                    'sent_at' => $failed ? null : $sentAt->min(CarbonImmutable::now()),
                ]);
            }
        }
    }

    private function weeklySchedule(): void
    {
        $week = SchedulePolicy::weekOf(SchedulePolicy::now())->subWeek();

        foreach ($this->demoMembers(5)->whereNotNull('email') as $member) {
            if (! ScheduleEmail::whereDate('week_start', $week->toDateString())->where('email', $member->email)->exists()) {
                ScheduleEmail::create([
                    'week_start' => $week->toDateString(),
                    'email' => $member->email,
                    'status' => ScheduleEmail::SENT,
                    'sent_at' => $week->subDay()->setTime(9, 0)->utc(),
                ]);
            }
        }
    }
}
