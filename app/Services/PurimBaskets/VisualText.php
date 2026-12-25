<?php

namespace App\Services\PurimBaskets;

/**
 * Puts one line of text in the order it is drawn, left to right. The PDF library draws letters in the order they are
 * stored, which prints Hebrew backwards. Lines must be broken before this, not after.
 */
class VisualText
{
    /** A stretch of Hebrew, with the numbers, spaces and punctuation inside it. */
    private const HEBREW_RUN = '/\p{Hebrew}(?:[^\p{L}]|\p{Hebrew})*(?<=[\p{Hebrew}\d])/u';

    private const MIRRORED = ['(' => ')', ')' => '(', '[' => ']', ']' => '['];

    public static function line(string $text): string
    {
        return preg_replace_callback(self::HEBREW_RUN, fn (array $run) => self::reverse($run[0]), $text) ?? $text;
    }

    private static function reverse(string $run): string
    {
        // A number stays whole, and a letter keeps its vowel points.
        preg_match_all('/\d+(?:[.,:\/-]\d+)*|\X/u', $run, $parts);

        return implode('', array_map(fn (string $part) => self::MIRRORED[$part] ?? $part, array_reverse($parts[0])));
    }
}
