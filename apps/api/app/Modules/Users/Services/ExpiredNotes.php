<?php

namespace App\Modules\Users\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A notes section whose heading ends in a date range, such as "This week's rules (7–13 Dec)",
 * "(30 Nov – 6 Dec)" or "(until 3 Jan)", belongs to that period: once its last day has passed,
 * the section and its subsections are removed.
 */
final class ExpiredNotes
{
    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    public static function clear(string $notes, CarbonInterface $today): string
    {
        $today = CarbonImmutable::instance($today)->startOfDay();
        $kept = [];
        $skipLevel = 0;

        foreach (explode("\n", $notes) as $line) {
            $level = preg_match('/^(#{1,6})\s/', $line, $m) ? strlen($m[1]) : 0;
            if ($skipLevel && (! $level || $level > $skipLevel)) {
                continue;
            }
            $skipLevel = 0;
            $end = $level ? self::endDate($line, $today) : null;
            if ($end && $end->lt($today)) {
                $skipLevel = $level;

                continue;
            }
            $kept[] = $line;
        }

        return rtrim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)));
    }

    /** The last day of a dated heading; without a year, the one closest to today. */
    public static function endDate(string $heading, CarbonInterface $today): ?CarbonImmutable
    {
        if (! preg_match('/^#{1,6}\s+.*\(([^)]*)\)\s*$/u', trim($heading), $m)) {
            return null;
        }
        $range = $m[1];

        preg_match_all('/\b([a-z]{3})[a-z]*\b/', strtolower($range), $words);
        $months = array_values(array_filter(array_map(
            fn (string $word) => array_search($word, self::MONTHS, true),
            $words[1],
        ), fn ($month) => $month !== false));
        preg_match_all('/\b(\d{1,2})\b/', $range, $days);
        $month = end($months);
        $day = (int) end($days[1]);
        if ($month === false || $day < 1 || $day > 31) {
            return null;
        }

        $date = function (int $year) use ($month, $day): CarbonImmutable {
            $first = CarbonImmutable::create($year, $month + 1, 1)->startOfDay();

            return $first->day(min($day, $first->daysInMonth));
        };
        if (preg_match('/\b(\d{4})\b/', $range, $year)) {
            return $date((int) $year[1]);
        }

        $base = (int) $today->year;
        $candidates = array_map($date, [$base - 1, $base, $base + 1]);
        usort($candidates, fn ($a, $b) => abs($a->diffInDays($today, false)) <=> abs($b->diffInDays($today, false)));

        return $candidates[0];
    }
}
