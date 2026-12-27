<?php

namespace App\Modules\Chat\Reasoning;

interface LanguageModel
{
    public function ready(): bool;

    public function reply(string $system, array $messages, array $tools): Turn;
}
