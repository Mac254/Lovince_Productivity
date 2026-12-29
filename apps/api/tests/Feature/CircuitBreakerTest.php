<?php

namespace Tests\Feature;

use App\Shared\Support\CircuitBreaker;
use RuntimeException;
use Tests\TestCase;

class CircuitBreakerTest extends TestCase
{
    public function test_it_opens_after_repeated_failures_and_skips_the_call(): void
    {
        $breaker = app(CircuitBreaker::class);
        $calls = 0;
        $failing = function () use (&$calls) {
            $calls++;
            throw new RuntimeException('down');
        };

        foreach (range(1, 3) as $attempt) {
            $this->assertSame('fallback', $breaker->call('remote', $failing, fn () => 'fallback'));
        }

        $this->assertTrue($breaker->open('remote'));
        $this->assertSame('fallback', $breaker->call('remote', $failing, fn () => 'fallback'));
        $this->assertSame(3, $calls);
    }

    public function test_it_tries_again_after_the_cooldown_and_closes_on_success(): void
    {
        $breaker = app(CircuitBreaker::class);
        foreach (range(1, 3) as $attempt) {
            $breaker->failure('remote');
        }

        $this->travel(61)->seconds();

        $this->assertFalse($breaker->open('remote'));
        $this->assertSame('ok', $breaker->call('remote', fn () => 'ok', fn () => 'fallback'));

        $breaker->failure('remote');
        $this->assertFalse($breaker->open('remote'));
    }

    public function test_one_failure_after_the_cooldown_opens_it_again(): void
    {
        $breaker = app(CircuitBreaker::class);
        foreach (range(1, 3) as $attempt) {
            $breaker->failure('remote');
        }

        $this->travel(61)->seconds();
        $breaker->failure('remote');

        $this->assertTrue($breaker->open('remote'));
    }

    public function test_circuits_are_independent(): void
    {
        $breaker = app(CircuitBreaker::class);
        foreach (range(1, 3) as $attempt) {
            $breaker->failure('claude');
        }

        $this->assertTrue($breaker->open('claude'));
        $this->assertFalse($breaker->open('broadcast'));
    }
}
