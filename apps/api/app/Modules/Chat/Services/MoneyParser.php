<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Str;

final class MoneyParser
{
    private const NUMBER = '(?<![\d.:,])\d[\d,]*(?:\.\d{1,2})?\s?k?\b';

    private const CURRENCY = '(?<![a-z])(?:kes|kshs?|sh)\.?';

    public const VERBS = 'spent|paid|bought|cost|sent|received|earned|collected|got|gave|borrowed|lent|repaid|returned|withdrew|moved|transferred|saved|deposited|topped up';

    private const LINKS = 'on|for|from|to|at|in|with|via|using|back|and|plus|by|as|of|that|which|was|because|so|then|total';

    private const COUNTED = 'at|page|chapter|poster|day|version|room|number|no|episode|week|step|part|unit|level|section|video|task|phase|sprint|grade|form|class|gate|floor|route';

    private const SMALLEST = 10;

    public const SPENT_ON = 'fare|fares|airtime|tokens?|kplc|electricity|lunch|breakfast|supper|dinner|uber|taxi|matatu|boda|bodaboda|fuel|parking|groceries|shopping|rent|water|bundles?|data|haircut|shaved?|snacks|food|soap|bread|milk|tea';

    private const PERSON = '(?:my |the )?(?<who>[a-z][a-z\'-]*)';

    private const NOBODY = ['loan', 'loans', 'debt', 'money', 'it', 'them', 'him', 'her', 'for', 'on', 'in', 'me', 'back', 'i', 'we'];

    public function read(string $text): array
    {
        $amounts = $this->amounts($text);
        if (! $amounts) {
            return [];
        }
        if (! preg_match('/\b(?:'.self::VERBS.')\b/i', $text, $verb)) {
            return $this->verbless($text);
        }
        if (count($amounts) === 1) {
            return [$this->entry($text, $amounts[0])];
        }

        return $this->items($text, $verb[0], count($amounts)) ?? [$this->unclear($text, $amounts)];
    }

    private function verbless(string $text): array
    {
        $priced = preg_match('/(?:'.self::CURRENCY.'\s*'.self::NUMBER.'|\d\s*(?:(?:kes|kshs?|bob|shillings?)|\/[=-]))$/i', $text) === 1;
        if (! $priced && (str_word_count($text) > 8 || preg_match('/^(?!(?:'.self::SPENT_ON.')\b)[a-z]+(?:ed|ing)\b/i', $text))) {
            return [];
        }

        return $this->items($text, '', count($this->amounts($text))) ?? [];
    }

    private function items(string $text, string $verb, int $expected): ?array
    {
        $groups = [];
        foreach (preg_split('/\s*,\s+(?:and\s+)?|\s+(?:and|plus|&|then|also)\s+/iu', $text) as $index => $segment) {
            $spoken = $index && $verb !== '' && ! preg_match('/\b(?:'.self::VERBS.')\b/i', $segment) ? "{$verb} {$segment}" : $segment;
            $found = count($this->amounts($spoken));
            if ($found > 1) {
                return null;
            }
            $last = array_key_last($groups);
            if ($last !== null && ($found === 0 || $groups[$last]['found'] === 0)) {
                $groups[$last]['text'] .= " and {$segment}";
                $groups[$last]['found'] += $found;
            } else {
                $groups[] = ['text' => $spoken, 'found' => $found];
            }
        }

        $entries = [];
        foreach ($groups as $group) {
            $amounts = $this->amounts($group['text']);
            if (count($amounts) !== 1) {
                return null;
            }
            $entries[] = $this->entry($group['text'], $amounts[0]);
        }

        return count($entries) === $expected ? $entries : null;
    }

    private function amounts(string $text): array
    {
        preg_match_all(
            '/(?<mark>'.self::CURRENCY.'\s*)?(?<number>'.self::NUMBER.')(?<unit>\s*(?:(?:kes|kshs?|bob|shillings?)\b|\/[=-]))?/iu',
            $text,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
        );

        $amounts = [];
        foreach ($matches as $match) {
            [$token, $at] = $match[0];
            $value = $this->value($match['number'][0]);
            $marked = $match['mark'][0] !== null || $match['unit'][0] !== null;
            if ((float) $value > 0 && ($marked || $this->looksPaid($text, $token, $at, (float) $value))) {
                $amounts[] = ['value' => $value, 'token' => $token, 'at' => $at];
            }
        }

        return $amounts;
    }

    private function looksPaid(string $text, string $token, int $at, float $value): bool
    {
        $before = substr($text, 0, $at);
        $after = substr($text, $at + strlen($token));
        $spent = preg_match('/\b(?:spent|paid|cost|bought)\b/i', $before) === 1;
        if (($value < self::SMALLEST && ! $spent && ! str_contains($token, '.')) || preg_match('/[–—-]\s*$/u', $before) || preg_match('/^\s*[–—-]\s*\d/u', $after) || preg_match('/^\s*(?::\d|am\b|pm\b|%)/i', $after)) {
            return false;
        }
        if (preg_match('/\b(?:'.self::COUNTED.')s?\s*$/i', $before) && ! (preg_match('/\bat\s*$/i', $before) && preg_match('/\b(?:bought|cost|paid)\b/i', $before))) {
            return false;
        }

        return preg_match('/^\s*(?:$|[,.;!?)&+]|(?:'.self::LINKS.'|also)\b)/i', $after) === 1
            || preg_match('/^\s*(?:'.self::SPENT_ON.')\b/i', $after) === 1
            || ($value >= 50 && preg_match('/\b(?:spent|cost|paid|received|earned|got|sent|gave|borrowed|lent|repaid)\s*$/i', $before) === 1);
    }

    private function value(string $number): string
    {
        $raw = strtolower(str_replace([',', ' '], '', $number));

        return str_ends_with($raw, 'k') ? (string) round((float) $raw * 1000, 2) : $raw;
    }

    private function entry(string $text, array $amount): array
    {
        $before = preg_replace('/\b(?:for|at|of)\s*$/i', '', substr($text, 0, $amount['at']));
        $rest = $this->tidy($before.' '.substr($text, $amount['at'] + strlen($amount['token'])));
        $loan = $this->loan($rest);
        $given = preg_match('/\bgot\s+(?:'.self::CURRENCY.'\s*)?$/i', substr($text, 0, $amount['at'])) === 1;
        $type = match (true) {
            $loan !== null => 'transfer',
            $given => 'income',
            default => $this->type($rest),
        };

        return ['amount' => $amount['value'], 'type' => $type, 'title' => $this->title($rest, $type, $loan !== null), ...($loan ?? [])];
    }

    private function unclear(string $text, array $amounts): array
    {
        $loan = $this->loan($text);
        $type = $loan ? 'transfer' : $this->type($text);

        return [
            'amount' => null,
            'amounts' => array_values(array_unique(array_column($amounts, 'value'))),
            'type' => $type,
            'title' => $this->title($text, $type, $loan !== null),
            ...($loan ?? []),
        ];
    }

    private function type(string $text): string
    {
        return match (true) {
            preg_match('/\b(?:received|earned|collected)\b|\b(?:sent|paid|gave|got|was) (?:me|paid)\b/i', $text) === 1 => 'income',
            preg_match('/\bgot\b(?!.*\bfor\b)/i', $text) === 1 => 'income',
            preg_match('/\b(?:moved|transferred|saved|withdrew|deposited)\b/i', $text) === 1 => 'transfer',
            default => 'expense',
        };
    }

    private function loan(string $text): ?array
    {
        $patterns = [
            'returned' => ['/^(?!i\b|we\b)'.self::PERSON.'\s+(?:has\s+)?(?:(?:paid|gave)\s+(?:me\s+)?back|repaid|paid\s+me\s+back|returned)\b/i', '/\b(?:got|received|collected)\b.*?\bback\s+from\s+'.self::PERSON.'/i'],
            'borrowed' => ['/\bborrowed\b.*?\b(?:from|on|through|via)\s+'.self::PERSON.'/i', '/\bborrowed\b/i'],
            'lent' => ['/\blent\b.*?\bto\s+'.self::PERSON.'/i', '/\blent\s+'.self::PERSON.'/i', '/\blent\b/i'],
            'repaid' => ['/\bpaid\s+'.self::PERSON.'\s+back\b/i', '/\b(?:repaid|(?:paid|gave)\s+back)\s+(?:to\s+)?'.self::PERSON.'/i', '/\breturned\s+to\s+'.self::PERSON.'/i', '/\brepaid\b|\bpaid\s+back\b/i'],
        ];
        foreach ($patterns as $loan => $forms) {
            foreach ($forms as $form) {
                if (preg_match($form, $text, $match)) {
                    $who = strtolower($match['who'] ?? '');

                    return ['loan' => $loan, 'who' => $who === '' || in_array($who, self::NOBODY, true) ? null : $who];
                }
            }
        }

        return null;
    }

    private function title(string $text, string $type, bool $loan): string
    {
        if (! $loan) {
            $text = preg_replace(['/^\s*(?:spent|paid|bought|cost|got(?: paid)?)\b(?! me\b)\s*(?:on|for)?/i', '/\s+cost$/i'], '', $text);
        }

        return Str::ucfirst($this->tidy($text)) ?: ['income' => 'Money received', 'transfer' => 'Transfer', 'expense' => 'Expense'][$type];
    }

    private function tidy(string $text): string
    {
        $text = preg_replace(['/\s+/', '/\s+([,.])/'], [' ', '$1'], $text);

        return trim((string) preg_replace('/\s+(?:for|in|on|at|from|and|of|to|was|were|is)$/i', '', trim($text, " \t,.-")), " \t,.-");
    }
}
