<?php

namespace App\Shared\Support;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Throwable;

final class CircuitBreaker
{
    public function __construct(
        private readonly Repository $cache,
        private readonly int $threshold = 3,
        private readonly int $cooldown = 60,
    ) {}

    public function open(string $name): bool
    {
        return (int) $this->cache->get($this->key($name, 'until'), 0) > time();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @param  Closure(): T  $fallback
     * @return T
     */
    public function call(string $name, Closure $action, Closure $fallback): mixed
    {
        if ($this->open($name)) {
            return $fallback();
        }

        try {
            $result = $action();
        } catch (Throwable $error) {
            $this->failure($name, $error);

            return $fallback();
        }

        $this->success($name);

        return $result;
    }

    public function success(string $name): void
    {
        $this->cache->forget($this->key($name, 'failures'));
        $this->cache->forget($this->key($name, 'until'));
    }

    public function failure(string $name, ?Throwable $error = null): void
    {
        $failures = (int) $this->cache->get($this->key($name, 'failures'), 0) + 1;
        $this->cache->put($this->key($name, 'failures'), $failures, $this->cooldown * 10);

        if ($failures >= $this->threshold) {
            $this->cache->put($this->key($name, 'until'), time() + $this->cooldown, $this->cooldown);
            $this->cache->put($this->key($name, 'failures'), $this->threshold - 1, $this->cooldown * 10);
            Log::warning('Circuit opened', ['circuit' => $name, 'error' => $error ? $error::class : null]);
        }
    }

    private function key(string $name, string $part): string
    {
        return "circuit:{$name}:{$part}";
    }
}
