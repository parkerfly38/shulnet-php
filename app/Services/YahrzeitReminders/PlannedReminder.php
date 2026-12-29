<?php

namespace App\Services\YahrzeitReminders;

use App\Models\Member;
use App\Models\Yahrzeit;
use App\Models\YahrzeitReminder;
use Carbon\CarbonImmutable;

/** One reminder that hasn't gone out: who gets it, about which yahrzeit, and when. */
final readonly class PlannedReminder
{
    /** @param  list<string>  $deviceTokens */
    public function __construct(
        public Yahrzeit $yahrzeit,
        public Member $member,
        public CarbonImmutable $sendOn,
        public CarbonImmutable $observedOn,
        public int $hebrewYear,
        public int $daysBefore,
        public ?string $email,
        public array $deviceTokens,
        public ?string $phone = null,
    ) {}

    /** False when there is no address, device or phone to send to. */
    public function reachable(): bool
    {
        return $this->email !== null || $this->deviceTokens !== [] || $this->phone !== null;
    }

    public function memberName(): string
    {
        return trim("{$this->member->first_name} {$this->member->last_name}");
    }

    /** What makes it the same reminder: this mourner, this yahrzeit, this year, this step. */
    public function step(): array
    {
        return [
            'yahrzeit_id' => $this->yahrzeit->id,
            'member_id' => $this->member->id,
            'hebrew_year' => $this->hebrewYear,
            'days_before' => $this->daysBefore,
        ];
    }

    public function key(): string
    {
        return self::keyOf($this->step());
    }

    public static function keyOf(array|YahrzeitReminder $step): string
    {
        return "{$step['yahrzeit_id']}-{$step['member_id']}-{$step['hebrew_year']}-{$step['days_before']}";
    }
}
