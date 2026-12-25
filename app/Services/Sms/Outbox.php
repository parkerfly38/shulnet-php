<?php

namespace App\Services\Sms;

use App\Models\Member;
use App\Models\SmsBatch;
use App\Models\SmsConsent;
use App\Models\SmsMessage;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Where a text is written down before it goes out. Queues only for members who agreed; Sender does the sending. */
class Outbox
{
    /** The longest text the office can write. Twilio allows 1,600 characters, including the two parts added below. */
    public const MAX_LENGTH = 1000;

    public function __construct(private readonly Consents $consents, private readonly SettingsService $settings) {}

    /** Every text says who it is from. */
    public function prefix(): string
    {
        return $this->settings->organizationName().': ';
    }

    /** And how to stop them. */
    public function suffix(): string
    {
        return "\nReply STOP to opt out.";
    }

    /** @return Collection<int, SmsConsent> one per number, so a household that shares a phone gets one text */
    public function recipients(Audience $audience): Collection
    {
        return $this->consents->active()
            ->whereIn('member_id', $audience->members()->select('members.id'))
            ->orderBy('member_id')->get()->unique('phone')->values();
    }

    /** Null when nobody in the audience agreed to texts, or texting is off. */
    public function send(Audience $audience, string $text, User $sender): ?SmsBatch
    {
        $recipients = SmsSettings::ready() ? $this->recipients($audience) : new Collection;

        if ($recipients->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($audience, $text, $sender, $recipients) {
            $batch = SmsBatch::create([
                'body' => $text,
                'audience' => $audience->kind,
                'audience_name' => $audience->name(),
                'created_by_name' => $sender->name,
            ]);

            foreach ($recipients->chunk(50) as $chunk) {
                SmsMessage::insert($chunk->map(fn (SmsConsent $consent) => [
                    'sms_batch_id' => $batch->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ] + $this->row($consent->member_id, $consent->phone, $text, SmsMessage::OFFICE))->values()->all());
            }

            return $batch;
        });
    }

    /** Queue a reminder to one member. Null when they may not be texted, or texting is off. */
    public function remind(Member $member, string $text, string $kind): ?SmsMessage
    {
        $phone = SmsSettings::ready() ? $this->consents->phoneFor($member) : null;

        return $phone === null ? null : SmsMessage::create($this->row($member->id, $phone, $text, $kind));
    }

    /** Stop the texts of a batch that haven't gone out. */
    public function cancel(SmsBatch $batch): int
    {
        return $batch->messages()->where('status', SmsMessage::QUEUED)->update(['status' => SmsMessage::CANCELLED]);
    }

    /** @return array<string, mixed> */
    private function row(int $memberId, string $phone, string $text, string $kind): array
    {
        return [
            'member_id' => $memberId,
            'phone' => $phone,
            'kind' => $kind,
            'body' => $this->prefix().$text.$this->suffix(),
            'status' => SmsMessage::QUEUED,
        ];
    }
}
