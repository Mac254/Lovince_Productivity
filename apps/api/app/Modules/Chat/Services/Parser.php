<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class Parser
{
    private const NUMBER = '(?<![\d.:])\d[\d,]*(?:\.\d{1,2})?\s?k?\b';

    private const CURRENCY = '(?:kes|kshs?|sh)\.?';

    private const PAST = '(?:i\s+|we\s+)?(?:also\s+|just\s+)?(?:read|wrote|made|built|bought|ran|sent|learnt|woke|slept|ate|met|swept|paid|spent|went|did|had|took|got|gave|saw|taught|fixed|drove|drew|cut|won|began|came|left|sold|withdrew|been|worked|(?!need|bleed|exceed|proceed|indeed|hundred)[a-z]{2,}ed)\b';

    private const WEEKDAYS = 'monday|tuesday|wednesday|thursday|friday|saturday|sunday';

    private const MONTHS = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    private const LONGEST = 720;

    public function parse(string $text, Carbon $today): array
    {
        $text = trim((string) preg_replace(['/\b([ap])\.m\.?/i', '/[ \t]+/', '/[’‘]/u'], ['$1m', ' ', "'"], $text));

        $journal = $this->journal($text, $today);
        if ($journal) {
            return [$journal];
        }

        $entries = [];
        $date = $today->copy();
        foreach ($this->sentences($text) as $sentence) {
            foreach ($this->clauses($sentence) as $clause) {
                $entry = $this->clause($clause, $date, $today);
                if ($entry) {
                    $date = $entry['date']->copy();
                    $entries[] = $entry;
                }
            }
        }

        return $entries;
    }

    private function journal(string $text, Carbon $today): ?array
    {
        $day = 'today|yesterday|(?:last\s+)?(?:'.self::WEEKDAYS.')|\d{1,2} days? ago|\d{1,2}(?:st|nd|rd|th)?\s+(?:of\s+)?(?:'.self::MONTHS.')';
        $pattern = '/^(?:(?:please\s+)?(?:add|write|save|put|create|make|draft)\s+)?(?:(?:this|it)\s+)?(?:(?:to|in|into)\s+)?(?:(?:my|the|a)\s+)?'
            .'(?:(?<before>'.$day.')(?:\'s)?\s+)?(?<name>journal|diary|note)(?:\s+entry)?(?:\s+(?:(?:for|on)\s+)?(?<after>'.$day.'))?'
            .'\s*(?:(?::|-|–|\bthat\b)\s*(?<text>.+))?[.!]?$/isu';
        if (! preg_match($pattern, $text, $match, PREG_UNMATCHED_AS_NULL)) {
            return null;
        }

        $said = trim((string) $match['text']);
        if ($said === '' && strtolower($match['name']) === 'note') {
            return null;
        }

        $date = $this->day($match['before'] ?? $match['after'], $today);

        return $said === ''
            ? $this->entry('journal', 'Journal for '.$date->format('l j F'), $date, ['draft' => true])
            : $this->entry('journal', $said, $date);
    }

    private function day(?string $day, Carbon $today): Carbon
    {
        if ($day === null) {
            return $today->copy();
        }
        if (preg_match('/^(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?('.self::MONTHS.')$/i', $day, $match)) {
            $date = Carbon::parse("{$match[1]} {$match[2]} {$today->year}");

            return $date->gt($today) ? $date->subYear() : $date;
        }

        return $this->takeDate(preg_match('/^(?:'.self::WEEKDAYS.')$/i', $day) ? "on {$day}" : $day, $today)[1] ?? $today->copy();
    }

    private function sentences(string $text): array
    {
        return array_filter(array_map(trim(...), preg_split('/\n+|;\s*|(?<=[a-z0-9)][.!?])\s+(?=\S)/iu', $text)));
    }

    private function clauses(string $sentence): array
    {
        if (str_ends_with($sentence, '?')) {
            return [$sentence];
        }

        $number = self::CURRENCY.'\s*'.self::NUMBER.'|'.self::NUMBER;
        $pieces = preg_split(
            '/\s*,?\s+(?:and\s+then|and|then)\s+(?='.self::PAST.')|\s*,\s*(?:and\s+)?(?='.self::PAST.')/iu',
            $sentence,
        );

        $clauses = [];
        foreach ($pieces as $piece) {
            if ($clauses && str_word_count($clauses[count($clauses) - 1]) < 2) {
                $clauses[count($clauses) - 1] .= " and {$piece}";

                continue;
            }
            $clauses[] = $piece;
        }

        return collect($clauses)->flatMap(function (string $clause) use ($number) {
            if (! preg_match('/^(?:.*?\b)?(spent|paid)\s+(?:'.$number.')\s+(?:on|for)\b/iu', $clause, $verb)) {
                return [$clause];
            }
            $parts = preg_split('/\s*(?:,\s*and|,|\band)\s+(?=(?:'.$number.')\s+(?:on|for)\s)/iu', $clause);

            return array_map(fn (string $part, int $i) => $i ? "{$verb[1]} {$part}" : $part, $parts, array_keys($parts));
        })->map(fn (string $clause) => trim($clause))->filter()->values()->all();
    }

    private function clause(string $clause, Carbon $date, Carbon $today): ?array
    {
        $original = trim($clause, " \t.!,");
        if ($original === '') {
            return null;
        }
        if (str_ends_with($clause, '?') || preg_match('/^(?:what|how|when|why|who|where|which|show|can you|could you|did i|have i)\b/i', $original)) {
            return $this->entry('question', $original, $date);
        }
        if (preg_match('/^(?:hi|hello|hey|yo|thanks|thank you|ok|okay|good (?:morning|afternoon|evening|night))\b[\s\w]{0,12}$/i', $original)) {
            return $this->entry('greeting', $original, $date);
        }
        if (preg_match('/\b(?:didn\'?t|did not|haven\'?t|have not|couldn\'?t|could not|wasn\'?t able|never|forgot to|skipped)\b/i', $original)) {
            return $this->entry('missed', $original, $date);
        }
        if (preg_match('/\b(?:tomorrow|next (?:week|month|'.self::WEEKDAYS.')|i will|i\'ll|will|going to|gonna|need to|have to|must|plan to|planning to|remind me|should|want to)\b/i', $original)) {
            return $this->entry('plan', $original, $date);
        }

        [$rest, $day] = $this->takeDate($original, $today);
        $day ??= $date;

        if (preg_match('/^(?:i\s+)?(?:feel|feeling|felt|i\'m|am|it was|today was|today is|yesterday was|the day was|grateful|thankful)\b/i', $original)) {
            return $this->entry('journal', $original, $day);
        }

        [$rest, $minutes] = $this->takeDuration($rest);
        $rest = $this->trimLead($rest);

        $money = $this->money($rest);
        if ($money) {
            return $this->entry($money['kind'], $money['title'], $day, ['amount' => $money['amount'], 'type' => $money['type'], 'text' => $original]);
        }

        if ($rest === '' || ! preg_match('/[a-z]{2}/i', $rest)) {
            return $this->entry('unclear', $original, $day);
        }

        $reading = preg_match('/^(?:finished\s+)?(?:read|reading|listened|listening)\b/i', $rest) === 1;
        $chapters = $reading && preg_match('/\b(\d{1,2}|a|one|two|three|four|five)\s+chapters?\b/i', $rest, $match)
            ? (int) (['a' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5][strtolower($match[1])] ?? $match[1])
            : 0;
        $ongoing = preg_match('/^(?:worked on|working on|continued|continuing|started|starting)\b/i', $rest) === 1;

        return $this->entry($reading ? 'reading' : 'activity', Str::ucfirst($rest), $day, [
            'minutes' => $minutes, 'chapters' => $chapters, 'ongoing' => $ongoing, 'text' => Str::ucfirst($original),
        ]);
    }

    private function takeDate(string $text, Carbon $today): array
    {
        $patterns = [
            '/\b(?:yesterday|last night)(?:\s+(?:morning|afternoon|evening|night))?\b(?!\'s)/i' => fn () => $today->copy()->subDay(),
            '/\b(?:today|tonight|this (?:morning|afternoon|evening))\b(?!\'s)/i' => fn () => $today->copy(),
            '/\b(\d{1,2}) days? ago\b/i' => fn (array $match) => $today->copy()->subDays((int) $match[1]),
            '/\b(?:on|last)\s+('.self::WEEKDAYS.')\b(?!\'s)|^('.self::WEEKDAYS.')\b\s*[:,]?(?!\'s)/i' => function (array $match) use ($today) {
                $day = Carbon::parse($match[2] ?? $match[1])->dayOfWeek;
                $back = ($today->dayOfWeek - $day + 7) % 7;

                return $today->copy()->subDays($back === 0 && str_starts_with(strtolower($match[0]), 'last') ? 7 : $back);
            },
        ];
        foreach ($patterns as $pattern => $resolve) {
            if (preg_match($pattern, $text, $match)) {
                return [$this->tidy(preg_replace($pattern, ' ', $text, 1)), $resolve($match)];
            }
        }

        return [$text, null];
    }

    private function takeDuration(string $text): array
    {
        $lead = '(?:\b(?:spent|for|took|in)\s+)?(?:(?:about|around|almost|nearly)\s+)?';
        $time = '(\d{1,2})(?::(\d{2}))?\s*(am|pm)?';
        if (preg_match('/(?:\bfrom\s+)?\b'.$time.'\s*(?:-|–|to|until)\s*'.$time.'\b/iu', $text, $match, PREG_UNMATCHED_AS_NULL)
            && (($match[2] ?? null) !== null || ($match[3] ?? null) || ($match[6] ?? null))) {
            $end = $this->minuteOfDay($match[4], $match[5] ?? null, $match[6] ?? null);
            $start = $this->minuteOfDay($match[1], $match[2] ?? null, $match[3] ?? $match[6] ?? null);
            if (! ($match[3] ?? null) && $start !== null && $end !== null && $start > $end) {
                $start -= 720;
            }
            $minutes = $start === null || $end === null ? 0 : ($end - $start + 1440) % 1440;
            if ($minutes > 0 && $minutes <= self::LONGEST) {
                return [$this->tidy(str_replace($match[0], ' ', $text)), $minutes];
            }
        }

        $patterns = [
            '/'.$lead.'\ban hour and a half\b/i' => fn () => 90,
            '/'.$lead.'\b(?:half an hour|half hour)\b/i' => fn () => 30,
            '/'.$lead.'\b(?:an|one) hour\b/i' => fn () => 60,
            '/'.$lead.'\b(\d{1,2}(?:\.\d{1,2})?)\s*(?:hours?|hrs?|h)(?:\s*(?:and\s+)?(\d{1,2})\s*(?:minutes?|mins?|m)?)?\b/i' => fn (array $match) => (int) round((float) $match[1] * 60) + (int) ($match[2] ?? 0),
            '/'.$lead.'\b(\d{1,3})\s*(?:minutes?|mins?)\b/i' => fn (array $match) => (int) $match[1],
        ];
        foreach ($patterns as $pattern => $resolve) {
            if (preg_match($pattern, $text, $match)) {
                $minutes = $resolve($match);
                if ($minutes > 0 && $minutes <= self::LONGEST) {
                    return [$this->tidy(preg_replace($pattern, ' ', $text, 1)), $minutes];
                }
            }
        }

        return [$text, null];
    }

    private function minuteOfDay(string $hour, ?string $minute, ?string $half): ?int
    {
        $hour = (int) $hour;
        $minute = (int) $minute;
        if ($hour > 23 || $minute > 59 || ($half && $hour > 12)) {
            return null;
        }
        if ($half) {
            $hour = $hour % 12 + (strtolower($half) === 'pm' ? 12 : 0);
        }

        return $hour * 60 + $minute;
    }

    private function money(string $text): ?array
    {
        $verbs = '/\b(spent|paid|bought|cost|sent|received|earned|collected|got|borrowed|lent|repaid|withdrew|moved|transferred|saved)\b/i';
        if (! preg_match($verbs, $text, $verb)) {
            return null;
        }

        $marked = '/'.self::CURRENCY.'\s*('.self::NUMBER.')|('.self::NUMBER.')\s*(?:kes|kshs?|bob|shillings?|\/=|\/-)(?!\w)/i';
        $bare = '/\b(?:spent|paid|cost|sent|received|earned|collected|got|borrowed|lent|repaid|withdrew|moved|transferred|saved|for|at)\s+('.self::NUMBER.')(?!\s*(?::|am\b|pm\b|%))|('.self::NUMBER.')$/i';
        if (! preg_match($marked, $text, $match) && ! preg_match($bare, $text, $match)) {
            return null;
        }

        $raw = strtolower(str_replace([',', ' '], '', ($match[1] ?? '') !== '' ? $match[1] : $match[2]));
        $amount = str_ends_with($raw, 'k') ? (string) ((float) $raw * 1000) : $raw;
        $word = strtolower($verb[1]);
        $type = match (true) {
            in_array($word, ['received', 'earned', 'collected'], true) || ($word === 'got' && ! preg_match('/\bfor\s/i', $text)) || preg_match('/\b(?:got|was) paid\b/i', $text) => 'income',
            in_array($word, ['moved', 'transferred', 'saved', 'withdrew'], true) => 'transfer',
            default => 'expense',
        };

        $number = ($match[1] ?? '') !== '' ? $match[1] : $match[2];
        $title = preg_replace('/(?:\b(?:for|at|of)\s+)?(?:'.self::CURRENCY.'\s*)?'.preg_quote($number, '/').'\s*(?:kes|kshs?|bob|shillings?|\/=|\/-)?/i', ' ', $text, 1);
        if (in_array($word, ['spent', 'paid', 'bought', 'cost', 'got'], true)) {
            $title = preg_replace('/^\s*(?:spent|paid|bought|cost|got(?: paid)?)\b\s*(?:on|for)?/i', '', $title);
        }
        $title = Str::ucfirst($this->tidy($title)) ?: ['income' => 'Money received', 'transfer' => 'Transfer', 'expense' => 'Expense'][$type];

        return ['kind' => in_array($word, ['borrowed', 'lent', 'repaid'], true) ? 'loan' : 'money', 'amount' => $amount, 'type' => $type, 'title' => $title];
    }

    private function trimLead(string $text): string
    {
        do {
            $before = $text;
            $text = $this->tidy(preg_replace('/^(?:so|then|and|also|just|well|i\'ve|i have|i|we)\s+(?!was\b)/i', '', $text));
        } while ($text !== $before);

        return $text;
    }

    private function tidy(string $text): string
    {
        $text = preg_replace(['/\s+/', '/\s+([,.])/'], [' ', '$1'], $text);

        return trim((string) preg_replace('/\s+(?:for|in|on|at|from|and)$/i', '', trim($text, " \t,.-–")), " \t,.-–");
    }

    private function entry(string $kind, string $title, Carbon $date, array $extra = []): array
    {
        return ['kind' => $kind, 'title' => $title, 'date' => $date->copy()->startOfDay(), ...$extra];
    }
}
