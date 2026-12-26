<?php

namespace App\Modules\Chat\Services;

final class ProjectModel
{
    private const WORD = '/[A-Z]+(?=[A-Z][a-z])|[A-Z]?[a-z]+|[A-Z]+|\d+/';

    private const SMOOTHING = 0.1;

    private const SHORTEST_NAME = 5;

    private ?array $model = null;

    public function __construct(private readonly string $path) {}

    public function project(string $text, float $confidence): ?string
    {
        $chances = $this->chances($text);
        $guess = $chances && reset($chances) >= $confidence ? (string) array_key_first($chances) : null;

        return $this->named($text) ?? $guess;
    }

    private function named(string $text): ?string
    {
        $said = ' '.Words::plain($text).' ';
        $names = [];
        foreach (array_keys($this->model['counts']) as $project) {
            $words = Words::all(implode(' ', preg_split('/(?<=[a-z])(?=[A-Z])/', (string) $project)));
            $name = implode(' ?', array_map(preg_quote(...), $words));
            if (strlen(implode('', $words)) >= self::SHORTEST_NAME && preg_match("/ {$name} /", $said)) {
                $names[(string) $project] = strlen($name);
            }
        }
        arsort($names);

        return $names ? (string) array_key_first($names) : null;
    }

    public function chances(string $text): array
    {
        $this->model ??= $this->load();
        $words = array_filter(self::words($text), fn (string $word) => isset($this->model['vocabulary'][$word]));
        if (! $words) {
            return [];
        }

        $size = count($this->model['vocabulary']) * self::SMOOTHING;
        $scores = [];
        foreach ($this->model['counts'] as $project => $counts) {
            $scores[$project] = 0.0;
            foreach ($words as $word) {
                $scores[$project] += log((($counts[$word] ?? 0) + self::SMOOTHING) / ($this->model['totals'][$project] + $size));
            }
        }

        $best = max($scores);
        $raw = array_map(fn (float $score) => exp(($score - $best) / $this->model['temperature']), $scores);
        $total = array_sum($raw);
        arsort($raw);

        return array_map(fn (float $value) => $value / $total, $raw);
    }

    private function load(): array
    {
        $saved = is_readable($this->path) ? json_decode((string) file_get_contents($this->path), true) : null;
        $counts = $saved['word_counts'] ?? [];
        $vocabulary = [];
        foreach ($counts as $words) {
            $vocabulary += $words;
        }

        return [
            'temperature' => $saved['temperature'] ?? 1,
            'counts' => $counts,
            'totals' => array_map(array_sum(...), $counts),
            'vocabulary' => $vocabulary,
        ];
    }

    private static function words(string $text): array
    {
        preg_match_all(self::WORD, $text, $found);
        $words = array_values(array_map(strtolower(...), array_filter($found[0], fn (string $word) => strlen($word) > 1)));
        $pairs = array_map(fn (string $first, string $second) => "{$first}_{$second}", array_slice($words, 0, -1), array_slice($words, 1));

        return [...$words, ...$pairs];
    }
}
