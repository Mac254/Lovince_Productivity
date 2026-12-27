<?php

namespace App\Modules\Chat\Services;

use Illuminate\Support\Collection;

final class Examples
{
    private const FILE = __DIR__.'/../Data/examples.json';

    private ?array $data = null;

    public function workLife(): array
    {
        return $this->read('work_life');
    }

    public function labelled(string $set, Collection $ids, int $weight = 1): array
    {
        $byName = $ids->mapWithKeys(fn (string $name, int $id) => [mb_strtolower($name) => $id]);

        return collect($this->read($set))
            ->map(fn (array $example) => [$example[0], $byName[mb_strtolower($example[1])] ?? null])
            ->filter(fn (array $example) => $example[1] !== null)
            ->flatMap(fn (array $example) => array_fill(0, $weight, $example))
            ->values()->all();
    }

    private function read(string $set): array
    {
        $this->data ??= is_file(self::FILE) ? (json_decode((string) file_get_contents(self::FILE), true) ?: []) : [];

        return $this->data[$set] ?? [];
    }
}
