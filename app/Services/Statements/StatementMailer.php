<?php

namespace App\Services\Statements;

use App\Mail\StatementMail;
use App\Models\Donor;
use App\Models\EmailRecord;
use App\Models\EmailSetting;
use App\Models\Member;
use App\Models\StatementSend;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Emails statements through the server on the Email Settings page. A batch is written to `statement_sends`
 * first. The request sends the first few and `statements:send` the rest, so a big batch can't time out
 * halfway with no record of who got one.
 */
class StatementMailer
{
    /** A statement still "sending" after this long was cut off. */
    private const STALE_MINUTES = 15;

    public function __construct(
        private AccountStatements $accounts,
        private TaxStatements $taxes,
        private StatementLetters $letters,
        private SettingsService $settings,
    ) {}

    /**
     * Queue one statement per person. People with no email address, and those already queued for the same
     * statement, are left out.
     *
     * @param  iterable<Member|Donor>  $people
     * @return array{batch: string, queued: int, no_email: int}
     *
     * @throws StatementEmailException when Email Settings are not filled in
     */
    public function queue(string $type, iterable $people, CarbonImmutable $from, CarbonImmutable $to, User $by): array
    {
        $this->prepareMailer();

        $batch = (string) Str::uuid();
        $queued = $noEmail = 0;
        $waiting = StatementSend::where('type', $type)->whereDate('period_start', $from)->whereDate('period_end', $to)
            ->whereIn('status', [StatementSend::QUEUED, StatementSend::SENDING])->get()->map->giver_key->flip();

        foreach ($people as $person) {
            $email = trim((string) $person->email);

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $noEmail++;
            } elseif (! $waiting->has(self::key($person))) {
                StatementSend::create([
                    'batch' => $batch,
                    'type' => $type,
                    'member_id' => $person instanceof Member ? $person->id : null,
                    'donor_id' => $person instanceof Donor ? $person->id : null,
                    'email' => $email,
                    'period_start' => $from,
                    'period_end' => $to,
                    'status' => StatementSend::QUEUED,
                    'sent_by' => $by->id,
                ]);
                $queued++;
            }
        }

        return ['batch' => $batch, 'queued' => $queued, 'no_email' => $noEmail];
    }

    /**
     * Send up to $limit queued statements, oldest first.
     *
     * @return array{sent: int, failed: int}
     *
     * @throws StatementEmailException when Email Settings are not filled in; everything stays queued
     */
    public function sendQueued(int $limit, ?string $batch = null): array
    {
        StatementSend::where('status', StatementSend::SENDING)->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => StatementSend::FAILED, 'error' => 'Sending was interrupted, so it may or may not have arrived.']);

        $sends = StatementSend::with(['member', 'donor'])->where('status', StatementSend::QUEUED)
            ->when($batch, fn ($q) => $q->where('batch', $batch))->orderBy('id')->limit($limit)->get();
        $result = ['sent' => 0, 'failed' => 0];

        if ($sends->isEmpty()) {
            return $result;
        }

        $this->prepareMailer();

        foreach ($sends as $send) {
            // Only one sender gets each row, so nobody is emailed twice.
            if (! StatementSend::whereKey($send->id)->where('status', StatementSend::QUEUED)->update(['status' => StatementSend::SENDING])) {
                continue;
            }

            $result[$this->send($send) ? 'sent' : 'failed']++;
        }

        return $result;
    }

    private function send(StatementSend $send): bool
    {
        try {
            $mail = $this->mail($send);
            Mail::to($send->email)->send($mail);
        } catch (\Throwable $e) {
            report($e);
            $send->update(['status' => StatementSend::FAILED, 'error' => Str::limit($e->getMessage(), 250, '')]);

            return false;
        }

        $send->update(['status' => StatementSend::SENT, 'sent_at' => now()]);

        // Shows under Email Contact History on the member's page.
        if ($send->member_id) {
            EmailRecord::create([
                'member_id' => $send->member_id,
                'subject' => $mail->subjectLine,
                'from' => config('mail.from.address'),
                'to' => $send->email,
                'date_sent' => now(),
            ]);
        }

        return true;
    }

    private function mail(StatementSend $send): StatementMail
    {
        $person = $send->member ?? $send->donor ?? throw new \RuntimeException('This person has been deleted.');
        $organization = $this->settings->organizationName();

        if ($send->type === StatementSend::TYPE_TAX) {
            $year = $send->period_start->year;
            $statement = $this->taxes->forYear($year, [self::key($person)])->first() ?? throw new \RuntimeException("There are no contributions for {$year} any more.");
            $html = $this->letters->taxHtml($statement);
            $what = "{$year} tax statement";
            $file = "tax-statement-{$year}.pdf";
        } else {
            $statement = $this->accounts->forMembers(collect([$person]), $send->period_start, $send->period_end)->first();
            $html = $this->letters->accountHtml($statement);
            $what = 'account statement for '.$send->period_start->format('F j, Y').' to '.$send->period_end->format('F j, Y');
            $file = 'account-statement-'.$send->period_end->toDateString().'.pdf';
        }

        return new StatementMail("{$organization}: your {$what}", (string) $person->first_name, $what, $organization,
            $this->letters->pdf([$html])->output(), $file, $person instanceof Member);
    }

    private function prepareMailer(): void
    {
        try {
            EmailSetting::configureMailer();
        } catch (\Throwable $e) {
            throw new StatementEmailException(__('Email is not set up yet. Fill in Email Settings, or print the statements instead.'), 0, $e);
        }
    }

    private static function key(Member|Donor $person): string
    {
        return ($person instanceof Member ? 'm' : 'd').$person->id;
    }
}
