<?php

namespace App\Services;

use App\Mail\TorahHonorMail;
use App\Models\GabbaiAssignment;
use App\Models\SmsMessage;
use App\Services\Sms\Outbox;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails Torah honorees and records when each one was told, so nobody is emailed twice. Reminders can also go by text,
 * to members who agreed to texts.
 */
class HonorEmailService
{
    public const TEXT_REMINDERS = 'honor_reminder_text';

    public function __construct(private readonly Outbox $outbox, private readonly SettingsService $settings) {}

    /**
     * @param  iterable<GabbaiAssignment>  $assignments  with member loaded
     * @return array{sent: int, no_email: list<string>, failed: list<string>}
     */
    public function send(iterable $assignments, bool $reminder): array
    {
        $result = ['sent' => 0, 'no_email' => [], 'failed' => []];

        foreach ($assignments as $assignment) {
            $member = $assignment->member;

            if (! $member) {
                continue; // honor left unassigned
            }

            $name = trim("{$member->first_name} {$member->last_name}");

            $emailed = false;

            if ($member->email) {
                try {
                    Mail::to($member->email)->send(new TorahHonorMail($assignment, $reminder));
                    $emailed = true;
                } catch (Throwable $e) {
                    report($e);
                }
            }

            // Email and text are one reminder: it counts as sent once either gets through.
            if ($emailed || ($reminder && $this->text($assignment))) {
                $assignment->forceFill([$reminder ? 'reminded_at' : 'notified_at' => now()])->save();
                $result['sent']++;
            } else {
                $result[$member->email ? 'failed' : 'no_email'][] = $name;
            }
        }

        return $result;
    }

    private function text(GabbaiAssignment $assignment): bool
    {
        return $this->settings->get(self::TEXT_REMINDERS, 'false') === 'true' && $this->outbox->remind(
            $assignment->member,
            'Reminder: your Torah honor is '.HonorLetterService::honorName($assignment->honor).' on '.$assignment->date->format('l, F j').'.',
            SmsMessage::HONOR,
        ) !== null;
    }
}
