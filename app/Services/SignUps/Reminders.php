<?php

namespace App\Services\SignUps;

use App\Mail\SignUpReminderMail;
use App\Models\FormSlotClaim;
use App\Services\Events\ICalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails members about slots they took, the number of days before that the sheet asks for. */
class Reminders
{
    /**
     * Slots due a reminder, from today to the end of each sheet's window, so a missed day catches up. Someone who signed
     * up inside the window was just told, so they aren't reminded.
     *
     * @return Collection<int, FormSlotClaim>
     */
    public function due(CarbonImmutable $today): Collection
    {
        return FormSlotClaim::with(['slot.form', 'member'])
            ->whereNull('reminded_at')
            ->whereHas('slot', fn ($query) => $query->whereDate('date', '>=', $today->toDateString())
                ->whereHas('form', fn ($form) => $form->whereNotNull('reminder_days')))
            ->get()
            ->filter(function (FormSlotClaim $claim) use ($today) {
                $remindOn = $claim->slot->date->copy()->subDays($claim->slot->form->reminder_days)->toDateString();
                $signedUpOn = $claim->created_at->copy()->setTimezone(ICalendar::timezone())->toDateString();

                return $remindOn <= $today->toDateString() && $signedUpOn < $remindOn;
            })
            ->sortBy(fn (FormSlotClaim $claim) => $claim->slot->date->toDateString().$claim->slot->start_time)
            ->values();
    }

    /** @return array{sent: int, no_email: list<string>, failed: list<string>} */
    public function send(CarbonImmutable $today): array
    {
        $result = ['sent' => 0, 'no_email' => [], 'failed' => []];

        // One email per member and sheet, however many slots.
        $groups = $this->due($today)->groupBy(fn (FormSlotClaim $claim) => $claim->member_id.'-'.$claim->slot->form_id);

        foreach ($groups as $claims) {
            $member = $claims->first()->member;
            $name = trim("{$member->first_name} {$member->last_name}");

            if (! $member->email) {
                $result['no_email'][] = $name;

                continue;
            }

            try {
                Mail::to($member->email)->send(new SignUpReminderMail($claims->first()->slot->form, $member, $claims->pluck('slot')));
            } catch (Throwable $e) {
                report($e);
                $result['failed'][] = $name;

                continue;
            }

            $claims->each->update(['reminded_at' => now()]);
            $result['sent']++;
        }

        return $result;
    }
}
