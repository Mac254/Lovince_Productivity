<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Str;

final class Words
{
    private const COMMON = ['a', 'an', 'the', 'and', 'or', 'of', 'to', 'for', 'in', 'on', 'at', 'by', 'with', 'from', 'my', 'our', 'your', 'his', 'her', 'their', 'some', 'it', 'its', 'this', 'that', 'is', 'was', 'am', 'pm', 'i', 'me', 'we', 'up', 'out', 'then', 'also', 'have', 'had', 'has', 'did', 'do', 'done', 'go', 'went', 'got', 'get', 'finish', 'finished', 'complete', 'completed', 'worked', 'work', 'working', 'took', 'take', 'more', 'about'];

    private const IRREGULAR = ['read' => 'read', 'wrote' => 'write', 'written' => 'write', 'made' => 'make', 'built' => 'build', 'bought' => 'buy', 'ran' => 'run', 'sent' => 'send', 'learnt' => 'learn', 'woke' => 'wake', 'woken' => 'wake', 'eaten' => 'eat', 'taken' => 'take', 'drew' => 'draw', 'gave' => 'give', 'slept' => 'sleep', 'ate' => 'eat', 'met' => 'meet', 'swept' => 'sweep', 'cut' => 'cut', 'paid' => 'pay', 'taught' => 'teach'];

    public static function plain(?string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii(str_replace(["'", '’'], '', (string) $text)))));
    }

    public static function all(?string $text): array
    {
        $plain = self::plain($text);

        return $plain === '' ? [] : explode(' ', $plain);
    }

    public static function key(?string $text): array
    {
        return array_values(array_unique(array_map(self::stem(...), array_filter(
            self::all($text),
            fn (string $word) => strlen($word) > 1 && ! in_array($word, self::COMMON, true),
        ))));
    }

    private static function stem(string $word): string
    {
        if (isset(self::IRREGULAR[$word])) {
            return self::IRREGULAR[$word];
        }
        if (strlen($word) > 5 && preg_match('/^(.+?)(ings?|ed|es|s)$/', $word, $match) && strlen($match[1]) >= 3) {
            $word = $match[1];

            return preg_match('/([bdgmnprt])\1$/', $word) ? substr($word, 0, -1) : rtrim($word, 'e');
        }

        return strlen($word) > 3 ? rtrim(rtrim($word, 's'), 'e') : $word;
    }
}
