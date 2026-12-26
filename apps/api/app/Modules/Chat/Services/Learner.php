<?php

namespace App\Modules\Chat\Services;

final class Learner
{
    private const SMOOTHING = 0.1;

    private const TEMPERATURE = 1.5;

    private array $counts = [];

    private array $totals = [];

    private array $examples = [];

    private array $vocabulary = [];

    public function __construct(iterable $examples)
    {
        foreach ($examples as [$text, $label]) {
            $this->examples[$label] = ($this->examples[$label] ?? 0) + 1;
            foreach (Words::key($text) as $word) {
                $this->counts[$label][$word] = ($this->counts[$label][$word] ?? 0) + 1;
                $this->totals[$label] = ($this->totals[$label] ?? 0) + 1;
                $this->vocabulary[$word] = true;
            }
        }
    }

    public function guess(string $text, float $confidence): int|string|null
    {
        $words = array_filter(Words::key($text), fn (string $word) => isset($this->vocabulary[$word]));
        if (! $words) {
            return null;
        }

        $size = count($this->vocabulary) * self::SMOOTHING;
        $all = array_sum($this->examples);
        $scores = [];
        foreach ($this->counts as $label => $counts) {
            $scores[$label] = log($this->examples[$label] / $all);
            foreach ($words as $word) {
                $scores[$label] += log((($counts[$word] ?? 0) + self::SMOOTHING) / ($this->totals[$label] + $size));
            }
        }

        arsort($scores);
        $best = reset($scores);
        $spread = array_sum(array_map(fn (float $score) => exp(($score - $best) / self::TEMPERATURE), $scores));

        return 1 / $spread >= $confidence ? array_key_first($scores) : null;
    }
}
