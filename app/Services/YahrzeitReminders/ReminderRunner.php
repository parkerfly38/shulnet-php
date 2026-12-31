<?php

namespace App\Services\YahrzeitReminders;

use App\Mail\YahrzeitReminderMail;
use App\Models\EmailRecord;
use App\Models\YahrzeitReminder;
use App\Models\SmsMessage;
use App\Services\FirebaseService;
use App\Services\Sms\Outbox;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sends the reminders that are due today. A reminder is written down before it goes out, and the table allows one
 * row per mourner, yahrzeit, year and step, so none can go out twice.
 */
class ReminderRunner
{
    public function __construct(private readonly ReminderSchedule $schedule, private readonly Outbox $outbox) {}

    /**
     * Does nothing while reminders are off.
     *
     * @return array{sent: int, unreachable: list<string>, failed: list<string>} the lists hold "mourner (deceased)"
     */
    public function run(): array
    {
        $result = ['sent' => 0, 'unreachable' => [], 'failed' => []];
        $today = ReminderSchedule::today();

        foreach (ReminderPolicy::enabled() ? $this->schedule->between($today, $today) : [] as $planned) {
            $label = "{$planned->memberName()} ({$planned->yahrzeit->name})";

            if (! $planned->reachable()) {
                $result['unreachable'][] = $label;
            } elseif ($reminder = $this->claim($planned)) {
                if ($this->send($reminder, $planned)) {
                    $result['sent']++;
                } else {
                    $result['failed'][] = $label;
                }
            }
        }

        return $result;
    }

    /** Take a reminder for this run. Null when another run has it or it has gone out. A failed one can be tried again. */
    private function claim(PlannedReminder $planned): ?YahrzeitReminder
    {
        $values = ['status' => YahrzeitReminder::SENDING, 'error' => null];

        if (YahrzeitReminder::where($planned->step())->where('status', YahrzeitReminder::FAILED)->update($values)) {
            return YahrzeitReminder::where($planned->step())->first();
        }

        try {
            return YahrzeitReminder::create($planned->step() + $values);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /** Email, push and text are one reminder: it counts as sent once any gets through. */
    private function send(YahrzeitReminder $reminder, PlannedReminder $planned): bool
    {
        $sentBy = [];
        $errors = [];

        foreach (array_filter([
            ReminderPolicy::EMAIL => $planned->email ? $this->email(...) : null,
            ReminderPolicy::PUSH => $planned->deviceTokens ? $this->push(...) : null,
            ReminderPolicy::TEXT => $planned->phone ? $this->text(...) : null,
        ]) as $channel => $deliver) {
            try {
                $deliver($planned);
                $sentBy[] = $channel;
            } catch (\Throwable $e) {
                report($e);
                $errors[] = "{$channel}: {$e->getMessage()}";
            }
        }

        $reminder->update([
            'status' => $sentBy ? YahrzeitReminder::SENT : YahrzeitReminder::FAILED,
            'sent_by' => $sentBy ? implode(',', $sentBy) : null,
            'sent_at' => $sentBy ? now() : null,
            'error' => $errors ? Str::limit(implode(' ', $errors), 250, '') : null,
        ]);

        if (in_array(ReminderPolicy::EMAIL, $sentBy, true)) {
            // Shows under Email Contact History on the member's page.
            EmailRecord::create([
                'member_id' => $planned->member->id,
                'subject' => Str::limit($this->mail($planned)->envelope()->subject, 250, ''),
                'from' => config('mail.from.address'),
                'to' => $planned->email,
                'date_sent' => now(),
            ]);
        }

        return $sentBy !== [];
    }

    private function email(PlannedReminder $planned): void
    {
        Mail::to($planned->email)->send($this->mail($planned));
    }

    private function mail(PlannedReminder $planned): YahrzeitReminderMail
    {
        return new YahrzeitReminderMail($planned->yahrzeit, $planned->observedOn->format('F j, Y'), $planned->memberName(), $planned->member);
    }

    /** Goes out within a minute, or after quiet hours. The text log says whether it arrived. */
    private function text(PlannedReminder $planned): void
    {
        $this->outbox->remind($planned->member, "Yahrzeit reminder: {$planned->yahrzeit->name}. {$this->when($planned)}", SmsMessage::YAHRZEIT)
            ?? throw new \RuntimeException('The member no longer agrees to texts.');
    }

    private function when(PlannedReminder $planned): string
    {
        $yahrzeit = $planned->yahrzeit;

        return "{$yahrzeit->hebrew_day_of_death} {$yahrzeit->hebrew_month_of_death} is {$planned->observedOn->format('l, F j')}, beginning the evening before.";
    }

    private function push(PlannedReminder $planned): void
    {
        $yahrzeit = $planned->yahrzeit;

        $result = app(FirebaseService::class)->sendToTokens(
            $planned->deviceTokens,
            "Yahrzeit reminder: {$yahrzeit->name}",
            $this->when($planned),
            ['type' => 'yahrzeit', 'yahrzeit_id' => (string) $yahrzeit->id, 'date' => $planned->observedOn->toDateString()],
        );

        if (! $result['success']) {
            throw new \RuntimeException($result['error'] ?? 'No device accepted the notification.');
        }
    }
}
