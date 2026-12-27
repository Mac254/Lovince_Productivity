<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

final class Parser
{
    private const NUMBER = '(?<![\d.:])\d[\d,]*(?:\.\d{1,2})?\s?k?\b';

    private const CURRENCY = '(?:kes|kshs?|sh)\.?';

    private const PAST = '(?:i\s+|we\s+)?(?:also\s+|just\s+)?(?:read|wrote|made|built|bought|ran|sent|learnt|woke|slept|ate|met|swept|paid|spent|went|did|had|took|got|gave|saw|taught|fixed|drove|drew|cut|won|began|came|left|sold|withdrew|been|worked|(?!need|bleed|exceed|proceed|indeed|hundred)[a-z]{2,}ed)\b';

    private const WEEKDAYS = 'monday|tuesday|wednesday|thursday|friday|saturday|sunday';

    private const MONTHS = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sep(?:t(?:ember)?)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    private const SMALL_TALK = '/^(?:(?:hi|hello|hey|yo|thanks|thank you|thx|asante|ok|okay|good ?(?:morning|afternoon|evening|night)|bye|goodbye|see you|habari|niaje|sasa|mambo|vipi|poa|lol|haha+|hmm+|wow|nice|cool|great|awesome|perfect|yes|yeah|yep|no|nope|sure|alright|fine|sorry|help|sup)(?: (?:there|again|bro|man|sir|buddy|friend|so much|a lot|very much|then|later|to you|yako|sana|you))?|how are you(?: (?:doing|today))*|how(?:\'s| is) it going|what(?:\'s| is) up|who are you|what can you do)$/i';

    private const HELLO = '/^(?:hi|hello|hey|good (?:morning|afternoon|evening))\s*[,!.]\s*(?=\S)/i';

    private const PLAN = '/^(?:(?:please|also|and|then|so|tomorrow|today|tonight|later|next week)\s+)*(?:(?:i|we)(?:\'m|\'ve| am| are| have)?\s*(?:\'ll|will|need to|have to|has to|got to|must|should|want to|plan to|planning to|going to|gonna|intend to)|remind me to|don\'t let me forget to|remember to|need to|have to)\s+(?!be\b|see\b|think\b|rest\b|sleep\b)(?<what>.+)$/i';

    private const DOING = '/^(?:i\'m|i am|we\'re|we are)\s+(?:now |still |just |currently )*(?!feeling|going|being|sleeping|resting|chilling|relaxing|starving|dying|missing|loving|enjoying)[a-z]+ing\b/i';

    private const LONGEST = 720;

    public function __construct(private readonly MoneyParser $money = new MoneyParser) {}

    public function parse(string $text, Carbon $today): array
    {
        $text = trim((string) preg_replace(['/\b([ap])\.m\.?/i', '/[ \t]+/', '/[’‘]/u'], ['$1m', ' ', "'"], $text));

        $text = (string) preg_replace(self::HELLO, '', $text);

        $journal = $this->journal($text, $today);
        if ($journal) {
            return [$journal];
        }

        $entries = [];
        $date = $today->copy();
        foreach ($this->sentences($text) as $sentence) {
            foreach ($this->clauses($sentence) as $clause) {
                foreach ($this->clause($clause, $date, $today) as $entry) {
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
            '/\s*,?\s+(?:and\s+then|and|then)\s+(?='.self::PAST.')|\s*,\s*(?:and\s+)?(?='.self::PAST.')|(?<=\d|am|pm)\s+(?=(?:i\s+|and\s+)?(?:woke|slept|got up|got out of bed|went to (?:bed|sleep))\b)/iu',
            $sentence,
        );

        $clauses = [];
        foreach ($pieces as $piece) {
            if ($clauses && preg_match('/^(?:paid|sent)\s+(?:to|by|via|from|with)\b[^\d]*$|^(?:paid|sent)$/i', $piece) && preg_match('/\d/', $clauses[count($clauses) - 1])) {
                $clauses[count($clauses) - 1] .= ", {$piece}";

                continue;
            }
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

    private function clause(string $clause, Carbon $date, Carbon $today): array
    {
        $original = trim($clause, " \t.!,");
        if ($original === '') {
            return [];
        }
        if (preg_match(self::SMALL_TALK, $original)) {
            return [$this->entry('greeting', $original, $date)];
        }
        if (str_ends_with($clause, '?') || preg_match('/^(?:what(?! a\b)|how|when|why|who|where|which|show|who|am i|do i|does|is my|are my|can you|could you|did i|have i)\b|^(?:my\s+)?(?:balances?|budgets?)$/i', $original)) {
            return [$this->entry('question', $original, $date)];
        }
        if (preg_match('/\b(?:didn\'?t|did not|haven\'?t|have not|couldn\'?t|could not|wasn\'?t able|never|forgot to|skipped)\b/i', $original)) {
            return [$this->entry('missed', $original, $date)];
        }
        if (preg_match(self::PLAN, $original, $match)) {
            [$plan, $due] = $this->takeDue($match['what'], $today);
            if (preg_match('/[a-z]{2}/i', $plan)) {
                return [$this->entry('plan', Str::ucfirst($plan), $date, ['due' => $due?->toDateString(), 'minutes' => null, 'text' => Str::ucfirst($original)])];
            }
        }
        if (preg_match(self::DOING, $original)) {
            return [$this->entry('doing', $original, $date)];
        }

        [$rest, $day] = $this->takeDate($original, $today);
        $day ??= $date;

        if (preg_match('/^(?:(?:i\'m|i am|i)\s+)?(?:so\s+)?(?:feel|feeling|felt|grateful|thankful|today was|yesterday was|the day was)\b/i', $original)) {
            return [$this->entry('journal', $original, $day)];
        }

        [$rest, $minutes] = $this->takeDuration($rest);
        $rest = $this->trimLead($this->dropClock($rest));

        $spending = array_map(
            fn (array $money) => $this->entry('money', $money['title'], $day, [...Arr::except($money, 'title'), 'text' => $original]),
            $this->money->read($rest),
        );
        if ($spending && $this->mentionsMoney($rest)) {
            return $spending;
        }

        if ($rest === '' || ! preg_match('/[a-z]{2}/i', $rest)) {
            return [$this->entry('unclear', $original, $day)];
        }

        $reading = preg_match('/^(?:finished\s+)?(?:read|reading|listened|listening)\b/i', $rest) === 1;
        $chapters = $reading && preg_match('/\b(\d{1,2}|a|one|two|three|four|five)\s+chapters?\b/i', $rest, $match)
            ? (int) (['a' => 1, 'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5][strtolower($match[1])] ?? $match[1])
            : 0;
        $now = preg_match('/^(?:i\'m|i am|we\'re|we are)\b/i', $original) === 1;
        $ongoing = preg_match('/^(?:worked on|working on|continued|continuing|started|starting|(?:wow\s+)?was\s+(?:doing|working on|practi[cs]ing|building|designing|coding|fixing))\b/i', $rest) === 1;
        $kind = match (true) {
            $now => 'moment',
            $reading => 'reading',
            $ongoing && ! Meaning::isLived($rest), Meaning::isWork($rest, $minutes) => 'activity',
            default => 'moment',
        };

        return [$this->entry($kind, Str::ucfirst($rest), $day, [
            'minutes' => $minutes, 'chapters' => $chapters, 'ongoing' => $ongoing,
            'text' => Str::ucfirst($kind === 'moment' ? preg_replace('/^(?:and|but|so|then|also)\s+/i', '', $original) : $original),
            ...($kind === 'moment' ? ['own' => ! $now && Meaning::isLived($rest), 'sure' => Meaning::isHappening($now ? $this->trimNow($rest) : $rest)] : []),
            ...($spending && $kind !== 'reading' ? ['spending' => $spending] : []),
        ])];
    }

    private function trimNow(string $text): string
    {
        return (string) preg_replace('/^(?:i\'m|am|we\'re|are)\s+(?:so |very |really |just |now )*/i', '', $text);
    }

    public function duration(string $text): ?int
    {
        $text = preg_replace('/^(?:it|that|this)\s+took\s+(?:me\s+)?/i', '', trim($text));
        [$rest, $minutes] = $this->takeDuration((string) $text);

        return trim($rest) === '' ? $minutes : null;
    }

    private function mentionsMoney(string $text): bool
    {
        return preg_match('/\b(?:'.MoneyParser::VERBS.')\b|(?<![a-z])(?:kes|kshs?|sh)\.?\s*\d|\d\s*(?:(?:kes|kshs?|bob|shillings?)\b|\/[=-])/i', $text) === 1
            || preg_match('/\b(?:'.MoneyParser::SPENT_ON.')\b/i', $text) === 1 && preg_match('/\d{2,}/', $text) === 1 && ! preg_match('/\d\s*(?:am|pm)\b|\d:\d/i', $text);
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

    private function takeDue(string $text, Carbon $today): array
    {
        $patterns = [
            '/\b(?:tomorrow)(?:\s+(?:morning|afternoon|evening|night))?\b/i' => fn () => $today->copy()->addDay(),
            '/\b(?:today|tonight|this (?:morning|afternoon|evening))\b/i' => fn () => $today->copy(),
            '/\bin (\d{1,2}) days?\b/i' => fn (array $match) => $today->copy()->addDays((int) $match[1]),
            '/\bnext week\b/i' => fn () => $today->copy()->addWeek()->startOfWeek(),
            '/\b(?:on|next|this|by)\s+('.self::WEEKDAYS.')\b/i' => fn (array $match) => $today->copy()->next(ucfirst(strtolower($match[1]))),
            '/\b(?:on|by)\s+(?:the\s+)?(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?('.self::MONTHS.')\b/i' => function (array $match) use ($today) {
                $date = Carbon::parse("{$match[1]} {$match[2]} {$today->year}");

                return $date->lt($today) ? $date->addYear() : $date;
            },
        ];
        foreach ($patterns as $pattern => $resolve) {
            if (preg_match($pattern, $text, $match)) {
                return [$this->tidy(preg_replace($pattern, ' ', $text, 1)), $resolve($match)];
            }
        }

        return [$this->tidy($text), null];
    }

    private function takeDuration(string $text): array
    {
        $lead = '(?:\b(?:spent|for|took|in)\s+)?(?:(?:about|around|almost|nearly)\s+)?';
        $time = '(\d{1,2})(?:(?::|\s)(\d{2}))?\s*(am|pm)?';
        if (preg_match('/(?:\bfrom\s+)?\b'.$time.'\s*(?:-|–|to|until|till|upto|up to)\s*'.$time.'\b/iu', $text, $match, PREG_UNMATCHED_AS_NULL)
            && (($match[2] ?? null) !== null || ($match[3] ?? null) || ($match[6] ?? null))) {
            $end = $this->minuteOfDay($match[4], $match[5] ?? null, $match[6] ?? null);
            $start = $this->minuteOfDay($match[1], $match[2] ?? null, $match[3] ?? ((int) $match[1] <= 12 ? $match[6] : null));
            if (! ($match[3] ?? null) && $start !== null && $end !== null && $start > $end && $start >= 720) {
                $start -= 720;
            }
            if (! ($match[6] ?? null) && $start !== null && $end !== null && $end < $start && $end + 720 > $start && $end < 720) {
                $end += 720;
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

    private function dropClock(string $text): string
    {
        $clock = '(?:at|around|about)\s+\d{1,2}(?:[:\s]\d{2})?\s*(?:am|pm)?';

        return $this->tidy((string) preg_replace('/^'.$clock.'\s+(?=[a-z])/i', '', $text));
    }

    private function trimLead(string $text): string
    {
        do {
            $before = $text;
            $text = $this->tidy(preg_replace('/^(?:so|then|and|also|just|now|well|i\'ve|i have|i|we)\s+(?!was\b)/i', '', $text));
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
