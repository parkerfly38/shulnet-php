<?php

namespace App\Services\Migration;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Parses the loosely formatted values that other systems export: "$1,234.50", "(25.00)", Excel date serials.
 */
final class Values
{
    public static function money(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        $text = trim((string) $value);
        $negative = str_starts_with($text, '(') && str_ends_with($text, ')') || str_starts_with($text, '-') || str_ends_with($text, '-');
        $digits = preg_replace('/[^0-9.]/', '', $text);

        if ($digits === '' || ! is_numeric($digits)) {
            throw new RowException("\"{$text}\" is not an amount.");
        }

        return round(((float) $digits) * ($negative ? -1 : 1), 2);
    }

    /** A Y-m-d date, from text in any format Carbon reads or an Excel date serial. */
    public static function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value > 59 && (float) $value < 100000) {
            return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }

        try {
            return Carbon::parse(trim((string) $value))->toDateString();
        } catch (\Throwable) {
            throw new RowException("\"{$value}\" is not a date.");
        }
    }

    public static function bool(mixed $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'y', 'yes', 'true', 't', 'x', 'deceased'], true);
    }

    public static function text(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** Lowercase letters and digits only, for matching headers and values by name. */
    public static function key(mixed $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $value));
    }
}
