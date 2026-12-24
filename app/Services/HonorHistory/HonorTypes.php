<?php

namespace App\Services\HonorHistory;

use App\Models\GabbaiAssignment;
use App\Services\HonorLetterService;
use Illuminate\Support\Collection;

/**
 * Kinds of honor. The honors page stores "3" and "M"; imported records may say "Aliyah 3", "Shlishi" or
 * "Maftir". Here they count as one kind.
 */
class HonorTypes
{
    /** A filter for every aliyah, Maftir included, as against other honors such as opening the ark. */
    public const ALIYOT = 'aliyot';

    private const MAFTIR = 'M';

    private const NAMES = [
        'kohen' => '1', 'kohein' => '1', 'cohen' => '1', 'levi' => '2', 'shlishi' => '3', 'revii' => '4',
        'chamishi' => '5', 'shishi' => '6', 'shevii' => '7', 'm' => self::MAFTIR, 'maftir' => self::MAFTIR,
    ];

    /** What honors of the same kind share: "1" and up, "M", or the text itself in lower case. */
    public static function key(string $honor): string
    {
        $text = mb_strtolower(trim($honor));
        if (preg_match('/^(?:ali?yah?\s*)?#?0*([1-9]\d*)(?:\s*\(.*\))?$/u', $text, $match)) {
            return $match[1];
        }

        return self::NAMES[str_replace(["'", '’', '׳'], '', $text)] ?? $text;
    }

    /** For people to read. */
    public static function name(string $honor): string
    {
        $key = self::key($honor);

        return __(HonorLetterService::honorName(self::isAliyah($key) ? $key : trim($honor)));
    }

    /** @return list<array{key: string, name: string}> the kinds on record: aliyot in order, then the rest by name */
    public static function onRecord(): array
    {
        return self::stored()
            ->unique(fn (string $honor) => self::key($honor))
            ->map(fn (string $honor) => ['key' => self::key($honor), 'name' => self::name($honor)])
            ->sortBy(fn (array $type) => match (true) {
                ctype_digit($type['key']) => sprintf('0%05d', $type['key']),
                $type['key'] === self::MAFTIR => '1',
                default => '2'.$type['key'],
            }, SORT_STRING)
            ->values()->all();
    }

    /** @return list<string> every stored spelling a filter covers */
    public static function spellings(string $filter): array
    {
        return self::stored()
            ->filter(fn (string $honor) => $filter === self::ALIYOT ? self::isAliyah(self::key($honor)) : self::key($honor) === $filter)
            ->values()->all();
    }

    private static function isAliyah(string $key): bool
    {
        return ctype_digit($key) || $key === self::MAFTIR;
    }

    /** @return Collection<int, string> */
    private static function stored(): Collection
    {
        return GabbaiAssignment::query()->whereNotNull('member_id')->distinct()->pluck('honor');
    }
}
