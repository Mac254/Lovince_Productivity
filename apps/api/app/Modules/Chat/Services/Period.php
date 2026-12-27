<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Carbon;

final class Period
{
    public const MONTHS = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

    public static function of(string $asked, Carbon $today, string $default): ?array
    {
        $day = fn (Carbon $from, Carbon $to, string $label) => ['from' => $from->startOfDay(), 'to' => $to->startOfDay(), 'label' => $label];
        $month = implode('|', self::MONTHS);

        if (preg_match('/\blast (\d{1,3}) days\b/', $asked, $match) && (int) $match[1] > 0) {
            return $day($today->copy()->subDays((int) $match[1] - 1), $today->copy(), "in the last {$match[1]} days");
        }
        if (preg_match("/\\b(?:in|during|for|since|this|last) ({$month})\\b(?: (\\d{4}))?|\\b({$month}) (\\d{4})\\b/", $asked, $match, PREG_UNMATCHED_AS_NULL)) {
            $number = array_search($match[1] ?? $match[3], self::MONTHS, true) + 1;
            $year = (int) ($match[2] ?? $match[4] ?? ($number > $today->month ? $today->year - 1 : $today->year));
            $from = Carbon::create($year, $number, 1);

            return $day($from->copy(), $from->copy()->endOfMonth(), 'in '.$from->format('F Y'));
        }

        if (preg_match('/\b(?:on|last) ((?:mon|tues|wednes|thurs|fri|satur|sun)day)\b/', $asked, $match)) {
            $date = $today->copy()->previous(ucfirst($match[1]));

            return $day($date->copy(), $date->copy(), 'on '.$date->format('l j F'));
        }

        $label = match (true) {
            preg_match('/\byesterdays?\b/', $asked) === 1 => 'yesterday',
            preg_match('/\b(?:todays?|daily|my day)\b/', $asked) === 1 => 'today',
            str_contains($asked, 'last week') => 'last week',
            preg_match('/\b(?:this weeks?|weekly|my week)\b/', $asked) === 1 => 'this week',
            str_contains($asked, 'last month') => 'last month',
            preg_match('/\b(?:this months?|monthly|my month)\b/', $asked) === 1 => 'this month',
            str_contains($asked, 'last year') => 'last year',
            preg_match('/\b(?:this years?|yearly|my year)\b/', $asked) === 1 => 'this year',
            preg_match('/\b(?:ago|since|between|before|after|until)\b/', $asked) === 1 => null,
            default => $default,
        };

        return match ($label) {
            'yesterday' => $day($today->copy()->subDay(), $today->copy()->subDay(), $label),
            'today' => $day($today->copy(), $today->copy(), $label),
            'last week' => $day($today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek(), $label),
            'this week' => $day($today->copy()->startOfWeek(), $today->copy(), $label),
            'last month' => $day($today->copy()->startOfMonth()->subMonth(), $today->copy()->startOfMonth()->subDay(), $label),
            'last year' => $day($today->copy()->startOfYear()->subYear(), $today->copy()->startOfYear()->subDay(), $label),
            'this year' => $day($today->copy()->startOfYear(), $today->copy(), $label),
            'this month' => $day($today->copy()->startOfMonth(), $today->copy(), $label),
            default => null,
        };
    }
}
