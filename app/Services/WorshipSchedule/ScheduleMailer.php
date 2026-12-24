<?php

namespace App\Services\WorshipSchedule;

use App\Mail\WeeklyScheduleMail;
use App\Models\Member;
use App\Models\ScheduleEmail;
use App\Models\ScheduleUnsubscribe;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Emails the weekly schedule. Each address is written down for the week before its email goes out, so a run that is
 * cut off can be finished by the next one without anybody getting two.
 */
class ScheduleMailer
{
    public function __construct(private readonly WeeklySchedule $schedule, private readonly SettingsService $settings) {}

    /** @return Collection<int, string> one per address, so a household that shares one gets one email */
    public function recipients(): Collection
    {
        return Member::where('member_type', 'member')
            ->where(fn ($q) => $q->where('deceased', false)->orWhereNull('deceased'))
            ->whereNotNull('email')->pluck('email')
            ->map(fn (string $email) => ScheduleUnsubscribe::normalize($email))
            ->filter(fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()->diff(ScheduleUnsubscribe::emails())->sort()->values();
    }

    /**
     * Send a week to everyone who hasn't had it. A week with no services isn't sent.
     *
     * @return array{sent: int, failed: list<string>}
     */
    public function send(CarbonImmutable $weekStart): array
    {
        $result = ['sent' => 0, 'failed' => []];
        $days = $this->schedule->from($weekStart);

        if (! collect($days)->pluck('entries')->flatten(1)->contains('kind', 'event')) {
            return $result;
        }

        foreach ($this->recipients() as $email) {
            if (! $record = $this->claim($weekStart, $email)) {
                continue;
            }

            try {
                Mail::to($email)->send(new WeeklyScheduleMail($this->settings->organizationName(), $days, ScheduleUnsubscribe::url($email)));
                $record->update(['status' => ScheduleEmail::SENT, 'sent_at' => now()]);
                $result['sent']++;
            } catch (\Throwable $e) {
                report($e);
                $record->update(['status' => ScheduleEmail::FAILED, 'error' => Str::limit($e->getMessage(), 250, '')]);
                $result['failed'][] = $email;
            }
        }

        return $result;
    }

    /** Null when another run has it or it has gone out. A failed one can be tried again. */
    private function claim(CarbonImmutable $weekStart, string $email): ?ScheduleEmail
    {
        $key = ['week_start' => $weekStart->toDateString(), 'email' => $email];
        $values = ['status' => ScheduleEmail::SENDING, 'error' => null];

        if (ScheduleEmail::where($key)->where('status', ScheduleEmail::FAILED)->update($values)) {
            return ScheduleEmail::where($key)->first();
        }

        try {
            return ScheduleEmail::create($key + $values);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
