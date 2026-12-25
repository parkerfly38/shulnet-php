<?php

namespace App\Services\YahrzeitReminders;

use App\Models\DeviceToken;
use App\Models\Member;
use App\Models\Yahrzeit;
use App\Models\YahrzeitReminder;
use App\Services\Events\ICalendar;
use App\Services\FirebaseService;
use App\Services\HebrewCalendarService;
use App\Services\Sms\Consents;
use App\Services\Sms\SmsSettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Works out which reminders go out on which days. Sends nothing, and answers whether or not reminders are on. */
class ReminderSchedule
{
    /** A reminder missed because a run didn't happen or sending failed can still go out this many days late. */
    private const CATCH_UP_DAYS = 3;

    public function __construct(private readonly HebrewCalendarService $calendar, private readonly Consents $consents) {}

    /** The synagogue's date, whatever time zone the server is in. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(now(ICalendar::timezone())->toDateString());
    }

    /**
     * Reminders still to be sent from one day through another, soonest first. The first day includes any that are
     * running late.
     *
     * @return Collection<int, PlannedReminder>
     */
    public function between(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $steps = collect();

        // Dates are worked out for every record, so load the mourners only for the ones that matter.
        foreach ($this->observed()->get(['id', 'hebrew_day_of_death', 'hebrew_month_of_death']) as $yahrzeit) {
            if ($date = $this->nextDate($yahrzeit, $from)) {
                foreach ($this->sendDates($date, $from, $to) as $days => $sendOn) {
                    $steps->push(['id' => $yahrzeit->id, 'date' => $date, 'days' => $days, 'send_on' => $sendOn]);
                }
            }
        }

        if ($steps->isEmpty()) {
            return collect();
        }

        $yahrzeits = collect();
        $done = collect();
        foreach ($steps->pluck('id')->unique()->chunk(500) as $ids) {
            $yahrzeits = $yahrzeits->concat(Yahrzeit::whereIn('id', $ids)
                ->with(['members' => fn ($q) => $this->living($q), 'members.user.activeDeviceTokens'])->get());
            $done = $done->concat(YahrzeitReminder::whereIn('yahrzeit_id', $ids)->where('status', '!=', YahrzeitReminder::FAILED)->get());
        }
        $yahrzeits = $yahrzeits->keyBy('id');
        $done = $done->keyBy(PlannedReminder::keyOf(...));

        $channels = ReminderPolicy::channels();
        $email = in_array(ReminderPolicy::EMAIL, $channels, true);
        $push = in_array(ReminderPolicy::PUSH, $channels, true) && FirebaseService::configured();
        $phones = in_array(ReminderPolicy::TEXT, $channels, true) && SmsSettings::ready()
            ? $this->consents->phonesFor($yahrzeits->flatMap(fn (Yahrzeit $y) => $y->members->modelKeys()))
            : [];

        return $steps
            ->flatMap(fn (array $step) => $yahrzeits[$step['id']]->members->map(fn (Member $member) => new PlannedReminder(
                yahrzeit: $yahrzeits[$step['id']],
                member: $member,
                sendOn: $step['send_on'],
                observedOn: $step['date'],
                hebrewYear: $this->calendar->gregorianToHebrew($step['date']->toDateString())['year'],
                daysBefore: $step['days'],
                email: $email ? ($member->email ?: $member->user?->email) ?: null : null,
                deviceTokens: $push ? ($member->user?->activeDeviceTokens->map(fn (DeviceToken $d) => $d->token)->all() ?? []) : [],
                phone: $phones[$member->id] ?? null,
            )))
            ->reject(fn (PlannedReminder $r) => $done->has($r->key()))
            ->sortBy(fn (PlannedReminder $r) => [$r->sendOn->toDateString(), $r->observedOn->toDateString(), $r->yahrzeit->name, $r->memberName()])
            ->values();
    }

    /** How many yahrzeits with mourners have no usable Hebrew date, and so never get a reminder. */
    public function undated(): int
    {
        $today = self::today();

        return $this->observed()->get(['id', 'hebrew_day_of_death', 'hebrew_month_of_death'])
            ->filter(fn (Yahrzeit $yahrzeit) => ! $this->nextDate($yahrzeit, $today))->count();
    }

    /**
     * The days on which a yahrzeit's reminders go out within a range, keyed by days before.
     *
     * @return array<int, CarbonImmutable>
     */
    private function sendDates(CarbonImmutable $observed, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $dates = [];
        $steps = ReminderPolicy::days();
        // Only the latest step reached can go out late, so a missed one is dropped once the next is due.
        $latest = collect($steps)->last(fn (int $days) => $observed->subDays($days)->lte($from));

        foreach ($steps as $days) {
            $date = $observed->subDays($days);

            if ($date->lt($from)) {
                // By the day itself it's too late: the yahrzeit began the evening before.
                if ($days !== $latest || $date->addDays(self::CATCH_UP_DAYS)->lt($from) || $from->gte($observed)) {
                    continue;
                }
                $date = $from;
            }

            if ($date->lte($to)) {
                $dates[$days] = $date;
            }
        }

        return $dates;
    }

    private function nextDate(Yahrzeit $yahrzeit, CarbonImmutable $from): ?CarbonImmutable
    {
        if (! $yahrzeit->hebrew_day_of_death || ! $yahrzeit->hebrew_month_of_death) {
            return null;
        }

        $date = $this->calendar->getNextYahrzeitDate((int) $yahrzeit->hebrew_day_of_death, $yahrzeit->hebrew_month_of_death, $from->toDateString());

        return $date ? CarbonImmutable::parse($date) : null;
    }

    private function observed(): Builder
    {
        return Yahrzeit::whereHas('members', fn ($q) => $this->living($q));
    }

    private function living($query)
    {
        return $query->where(fn ($q) => $q->where('members.deceased', false)->orWhereNull('members.deceased'));
    }
}
