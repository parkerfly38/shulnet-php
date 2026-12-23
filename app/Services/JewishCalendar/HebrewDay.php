<?php

namespace App\Services\JewishCalendar;

/**
 * A civil date and its Hebrew date (the one that began the evening before).
 * Months count from Tishrei = 1. Adar is always 7; Adar I, in leap years only, is 6. Nisan is 8.
 */
final readonly class HebrewDay
{
    private function __construct(
        /** Julian day number: consecutive days differ by one. */
        public int $jd,
        public int $year,
        public int $month,
        public int $day,
        /** 0 = Sunday ... 6 = Saturday */
        public int $weekday,
    ) {}

    /** @param  string  $date  Y-m-d */
    public static function fromDate(string $date): self
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return self::fromJd(gregoriantojd($month, $day, $year));
    }

    public static function fromJd(int $jd): self
    {
        [$month, $day, $year] = array_map('intval', explode('/', jdtojewish($jd)));

        return new self($jd, $year, $month === 6 && ! self::isLeapYear($year) ? 7 : $month, $day, ($jd + 1) % 7);
    }

    public static function jdOf(int $year, int $month, int $day): int
    {
        return jewishtojd($month, $day, $year);
    }

    public static function isLeapYear(int $year): bool
    {
        return (7 * $year + 1) % 19 < 7;
    }

    public function isShabbat(): bool
    {
        return $this->weekday === 6;
    }

    public function addDays(int $days): self
    {
        return self::fromJd($this->jd + $days);
    }

    /** Y-m-d */
    public function date(): string
    {
        [$month, $day, $year] = array_map('intval', explode('/', jdtogregorian($this->jd)));

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }
}
