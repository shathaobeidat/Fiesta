<?php

namespace Tests\Fakes;

use App\Services\Planner\PlannerAi;
use App\Services\Planner\PlannerAiUnavailable;

/** Stands in for Claude in tests: returns prepared answers (or fails) and records what it was asked. */
class FakePlannerAi extends PlannerAi
{
    public ?array $analyzeAnswer = null;
    public ?array $chooseAnswer = null;
    public array $calls = [];

    public function isConfigured(): bool
    {
        return true;
    }

    public function analyze(string $text, array $context): array
    {
        $this->calls[] = ['analyze', $text, $context];
        if ($this->analyzeAnswer === null) {
            throw new PlannerAiUnavailable('fake: unavailable');
        }

        return $this->analyzeAnswer;
    }

    public function choose(array $brief, array $candidates): array
    {
        $this->calls[] = ['choose', $brief, $candidates];
        if ($this->chooseAnswer === null) {
            throw new PlannerAiUnavailable('fake: unavailable');
        }

        return $this->chooseAnswer;
    }
}
