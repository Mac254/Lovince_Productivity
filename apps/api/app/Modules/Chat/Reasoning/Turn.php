<?php

namespace App\Modules\Chat\Reasoning;

final class Turn
{
    public function __construct(
        public readonly string $text,
        public readonly array $calls,
        public readonly array $content,
    ) {}

    public function wantsTools(): bool
    {
        return $this->calls !== [];
    }
}
