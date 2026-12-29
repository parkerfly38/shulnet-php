<?php

namespace App\Services\WorshipSchedule;

/**
 * One rule of a service: which days it is for and how its time is worked out.
 *
 * `anchor` is FIXED (then `time` is the time), or a zman to count `offset` minutes from: a key of
 * JewishCalendar\Zmanim, CANDLES or HAVDALAH. The result of a zman rule is rounded to a multiple of `round_to` minutes.
 */
final readonly class ServiceRule
{
    public const FIXED = 'fixed';

    public const CANDLES = 'candle_lighting';

    public const HAVDALAH = 'havdalah';

    public const ANCHORS = [
        self::FIXED, 'dawn', 'misheyakir', 'sunrise', 'shema', 'tefillah', 'midday', 'mincha_gedola', 'mincha_ketana', 'plag_hamincha',
        self::CANDLES, 'sunset', 'nightfall', self::HAVDALAH,
    ];

    public const ROUND_TO = [1, 5, 10, 15, 30];

    public const ROUNDING = ['nearest', 'down', 'up'];

    private function __construct(
        /** @var list<string> DayTypes */
        public array $days,
        /** @var list<int> 0 = Sunday ... 6 = Saturday; empty for any */
        public array $weekdays,
        public string $anchor,
        public ?string $time,
        public int $offset,
        public int $roundTo,
        public string $rounding,
    ) {}

    public static function fromArray(array $rule): self
    {
        return new self(
            $rule['days'],
            array_map('intval', $rule['weekdays'] ?? []),
            $rule['anchor'],
            $rule['time'] ?? null,
            (int) ($rule['offset'] ?? 0),
            (int) ($rule['round_to'] ?? 1),
            $rule['rounding'] ?? 'nearest',
        );
    }

    /** As stored in worship_services.rules and edited on the page. */
    public function toArray(): array
    {
        $fixed = $this->anchor === self::FIXED;

        return [
            'days' => $this->days,
            'weekdays' => $this->weekdays,
            'anchor' => $this->anchor,
            'time' => $fixed ? $this->time : null,
            'offset' => $fixed ? 0 : $this->offset,
            'round_to' => $fixed ? 1 : $this->roundTo,
            'rounding' => $fixed ? 'nearest' : $this->rounding,
        ];
    }

    /**
     * The rule a day follows: the one for its most particular type, then one limited to certain weekdays over one
     * that isn't, then the first listed.
     *
     * @param  list<self>  $rules
     * @param  list<string>  $dayTypes  from DayTypes::of()
     */
    public static function choose(array $rules, array $dayTypes, int $weekday): ?self
    {
        foreach ($dayTypes as $type) {
            $matching = array_filter($rules, fn (self $rule) => in_array($type, $rule->days, true)
                && ($rule->weekdays === [] || in_array($weekday, $rule->weekdays, true)));

            if ($matching) {
                return array_values(array_filter($matching, fn (self $rule) => $rule->weekdays !== []))[0] ?? array_values($matching)[0];
            }
        }

        return null;
    }
}
