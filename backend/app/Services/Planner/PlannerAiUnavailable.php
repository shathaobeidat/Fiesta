<?php

namespace App\Services\Planner;

use RuntimeException;

/** The AI could not give a usable answer (not configured, API error, refusal, invalid output). The planner then falls back to code-only rules. */
class PlannerAiUnavailable extends RuntimeException {}
