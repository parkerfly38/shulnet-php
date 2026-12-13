<?php

namespace App\Services\Fundraising;

use App\Mail\FundraisingMail;
use App\Models\EmailSetting;
use App\Models\FundraisingAppeal;
use App\Models\FundraisingCampaign;
use App\Models\FundraisingUnsubscribe;
use App\Models\Gift;
use App\Models\Pledge;
use App\Services\SettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails donors: thank-you letters, pledge reminders, year-end receipts and appeals.
 * Each method returns how many emails went out; givers without an email address are skipped.
 */
class FundraisingOutreachService
{
    public function __construct(
        protected FundraisingLetterService $letters,
        protected CampaignReportService $reports,
        protected SettingsService $settings,
    ) {}

    /**
     * Email a thank-you for each gift, with the letter attached, and mark the gifts thanked.
     *
     * @param  iterable<Gift>  $gifts
     */
    public function sendThankYous(iterable $gifts): int
    {
        $this->prepareMailer();
        $sent = 0;

        foreach ($gifts as $gift) {
            $gift->loadMissing(['member', 'donor', 'campaign']);
            $email = $gift->giver_email;

            if (! $email) {
                continue;
            }

            $html = $this->letters->thankYouHtml($gift);

            if ($this->send($email, 'Thank you for supporting '.$gift->campaign->name, $html, $html, 'thank-you.pdf')) {
                $gift->update(['thanked_at' => now()]);
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * @param  iterable<Pledge>  $pledges
     */
    public function sendReminders(FundraisingCampaign $campaign, iterable $pledges): int
    {
        $this->prepareMailer();
        $aging = collect($this->reports->pledgeAging($campaign)['rows'])->keyBy('pledge_id');
        $sent = 0;

        foreach ($pledges as $pledge) {
            $pledge->loadMissing(['member', 'donor']);

            if (! $pledge->giver_email || $pledge->balance <= 0) {
                continue;
            }

            $html = $this->letters->reminderHtml($pledge, $aging[$pledge->id] ?? []);

            if ($this->send($pledge->giver_email, 'Your '.$campaign->name.' pledge', $html, $html, 'pledge-reminder.pdf')) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Email each giver their statement of gifts for the year.
     */
    public function sendTaxReceipts(int $year, ?array $onlyGiverKeys = null): int
    {
        $this->prepareMailer();
        $sent = 0;

        foreach ($this->reports->giftsForYear($year) as $key => $gifts) {
            if ($onlyGiverKeys !== null && ! in_array($key, $onlyGiverKeys, true)) {
                continue;
            }

            $email = $gifts->first()->giver_email;

            if (! $email) {
                continue;
            }

            $html = $this->letters->taxReceiptHtml($gifts, $year);

            if ($this->send($email, $this->settings->organizationName()." {$year} contribution statement", $html, $html, "contributions-{$year}.pdf")) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Who an appeal would go to, with what it needs to personalize the message.
     *
     * @return Collection<int, array{email: string, first_name: string, full_name: string, balance: float}>
     */
    /** Who an appeal goes to: the chosen group, minus anyone who unsubscribed from appeals. */
    public function audience(FundraisingCampaign $campaign, string $audience): Collection
    {
        return $this->fullAudience($campaign, $audience)->reject($this->optedOut())->values();
    }

    /** How many people in the group are left out because they unsubscribed. */
    public function unsubscribedCount(FundraisingCampaign $campaign, string $audience): int
    {
        return $this->fullAudience($campaign, $audience)->filter($this->optedOut())->count();
    }

    private function optedOut(): \Closure
    {
        $emails = array_flip(FundraisingUnsubscribe::emails());

        return fn (array $r) => isset($emails[FundraisingUnsubscribe::normalize($r['email'])]);
    }

    private function fullAudience(FundraisingCampaign $campaign, string $audience): Collection
    {
        $rows = match ($audience) {
            'all_members' => $this->reports->eligibleMembers()->get()->map(fn ($m) => $this->recipient($m->email, $m->first_name, $m->last_name)),
            'not_given' => $this->reports->notYetGiven($campaign)->map(fn ($m) => $this->recipient($m->email, $m->first_name, $m->last_name)),
            'lapsed' => $this->reports->lapsed($campaign)->map(fn ($r) => $this->recipient($r['email'], ...$this->splitName($r['name']))),
            'open_pledges' => $this->reports->donors($campaign)->where('balance', '>', 0)
                ->map(fn ($r) => $this->recipient($r['email'], ...$this->splitName($r['name'])) + ['balance' => $r['balance']]),
            default => collect(),
        };

        return $rows->filter(fn ($r) => filter_var($r['email'], FILTER_VALIDATE_EMAIL))
            ->unique(fn ($r) => mb_strtolower($r['email']))
            ->values();
    }

    public function sendAppeal(FundraisingAppeal $appeal): int
    {
        $this->prepareMailer();
        $campaign = $appeal->campaign;
        $sent = 0;

        foreach ($this->audience($campaign, $appeal->audience) as $recipient) {
            $unsubscribeUrl = FundraisingUnsubscribe::url($recipient['email']);
            $html = $this->appealHtml($appeal, $recipient, $unsubscribeUrl);

            if ($this->send($recipient['email'], $this->personalize($appeal->subject, $campaign, $recipient, false), $html, unsubscribeUrl: $unsubscribeUrl)) {
                $sent++;
            }
        }

        $appeal->update(['sent_count' => $sent, 'sent_at' => now()]);

        return $sent;
    }

    /** The appeal as a recipient sees it; also used for the preview, where the unsubscribe link goes nowhere. */
    public function appealHtml(FundraisingAppeal $appeal, array $recipient, string $unsubscribeUrl = '#'): string
    {
        $campaign = $appeal->campaign;
        $body = nl2br($this->personalize($appeal->body, $campaign, $recipient, true));

        $button = $campaign->is_public
            ? '<p style="margin: 24px 0;"><a href="'.e($this->giveUrl($campaign)).'" style="background:#1e40af;color:#fff;padding:12px 22px;border-radius:6px;text-decoration:none;font-weight:bold;">Give to '.e($campaign->name).'</a></p>'
            : '';

        return '<div style="font-family: Arial, sans-serif; font-size: 15px; line-height: 1.6; color: #111;">'.$body.$button
            .'<p style="color:#666;font-size:12px;margin-top:28px;">'.e($this->settings->organizationName())
            .'<br>Don\'t want fundraising appeals? <a href="'.e($unsubscribeUrl).'" style="color:#666;">Unsubscribe</a>.</p></div>';
    }

    public function giveUrl(FundraisingCampaign $campaign): string
    {
        return url('/give/'.$campaign->slug);
    }

    private function personalize(string $text, FundraisingCampaign $campaign, array $recipient, bool $escape): string
    {
        $values = [
            '{{first_name}}' => $recipient['first_name'],
            '{{full_name}}' => $recipient['full_name'],
            '{{campaign_name}}' => $campaign->name,
            '{{organization_name}}' => $this->settings->organizationName(),
            '{{give_url}}' => $this->giveUrl($campaign),
            '{{pledge_balance}}' => number_format((float) ($recipient['balance'] ?? 0), 2),
        ];

        return $escape
            ? strtr(e($text), array_map(fn ($v) => e($v), $values))
            : strtr($text, $values);
    }

    private function recipient(?string $email, ?string $first, ?string $last): array
    {
        return [
            'email' => trim((string) $email),
            'first_name' => $first ?: 'Friend',
            'full_name' => trim(($first ?? '').' '.($last ?? '')) ?: 'Friend',
            'balance' => 0.0,
        ];
    }

    private function splitName(string $name): array
    {
        $parts = explode(' ', trim($name), 2);

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    /**
     * Point the mailer at the Email Settings page's server, or fail with a message staff can act on.
     *
     * @throws EmailNotConfiguredException
     */
    private function prepareMailer(): void
    {
        try {
            EmailSetting::configureMailer();
        } catch (\Throwable $e) {
            throw new EmailNotConfiguredException('Email is not set up yet. Fill in Email Settings, or print the letters instead.', 0, $e);
        }
    }

    private function send(string $email, string $subject, string $html, ?string $pdfHtml = null, ?string $pdfName = null, ?string $unsubscribeUrl = null): bool
    {
        try {
            $pdf = $pdfHtml ? $this->letters->pdf([$pdfHtml])->output() : null;
            Mail::to($email)->send(new FundraisingMail($subject, $html, $pdf, $pdfName, $unsubscribeUrl));

            return true;
        } catch (\Throwable $e) {
            Log::error('Fundraising email to '.$email.' failed: '.$e->getMessage());

            return false;
        }
    }
}
