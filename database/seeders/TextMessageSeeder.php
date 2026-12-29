<?php

namespace Database\Seeders;

use App\Models\SmsBatch;
use App\Models\SmsConsent;
use App\Models\SmsMessage;
use App\Services\Sms\Audience;
use App\Services\Sms\Consents;
use Database\Seeders\Concerns\SeedsDemoData;
use Illuminate\Database\Seeder;

/**
 * Consents and a log of texts. Every message is already finished, and texting stays off, so nothing is ever sent.
 * The phone numbers are from the 555-01xx range reserved for examples.
 */
class TextMessageSeeder extends Seeder
{
    use SeedsDemoData;

    public function run(Consents $consents): void
    {
        if (SmsBatch::exists()) {
            return;
        }

        $members = $this->demoMembers(7);
        foreach ($members as $index => $member) {
            $consents->optIn($member, '207-555-01'.(60 + $index), $index % 3 === 2 ? SmsConsent::OFFICE : SmsConsent::MEMBER);
        }
        $phones = $consents->phonesFor($members->pluck('id'));

        $batch = SmsBatch::create([
            'body' => 'Because of the snow, this evening\'s class will meet on Zoom only. Stay safe!',
            'audience' => Audience::MEMBERS,
            'created_by_name' => $this->admin()->name,
        ]);
        foreach ($members as $index => $member) {
            [$status, $error] = match ($index) {
                4 => [SmsMessage::UNDELIVERED, 'Unreachable destination handset'],
                5 => [SmsMessage::SENT, null],
                default => [SmsMessage::DELIVERED, null],
            };
            $this->message($member->id, $phones[$member->id], SmsMessage::OFFICE, $batch->body, $status, $error, $batch->id);
        }

        $first = $members->first();
        $this->message($first->id, $phones[$first->id], SmsMessage::HONOR, 'Reminder: you have Aliyah 3 (Shlishi) this Shabbat.', SmsMessage::DELIVERED);
        $this->message($members[1]->id, $phones[$members[1]->id], SmsMessage::INVOICE, 'Reminder: an invoice is due this week. You can pay in the member portal.', SmsMessage::DELIVERED);

        // One member opted out on the website, and another by texting STOP.
        $consents->optOut($members[5], SmsConsent::MEMBER);
        $consents->stop($phones[$members[6]->id]);
    }

    private function message(int $memberId, string $phone, string $kind, string $body, string $status, ?string $error = null, ?int $batchId = null): void
    {
        SmsMessage::create([
            'sms_batch_id' => $batchId,
            'member_id' => $memberId,
            'phone' => $phone,
            'kind' => $kind,
            'body' => $body,
            'status' => $status,
            'error' => $error,
            'sent_at' => now()->subDays(6),
        ]);
    }
}
