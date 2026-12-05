<?php

namespace App\Services\Planner;

use App\Models\Category;
use App\Models\EventType;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The planner's structured requirements ("filters"): what the customer wants.
 *
 * Whatever the AI extracts is checked here against the real lists (occasions,
 * categories, delivery areas) and against simple value rules. Anything invalid is
 * dropped, so the AI can never introduce a category, area or date we don't support.
 * What is still missing is decided here by code, not by the AI.
 */
class PlannerRequirements
{
    /** Needed before packages can be generated (approved 2026-12-04). The address is needed only to add to the bag. */
    public const REQUIRED = ['event_type', 'guest_count', 'budget', 'event_date', 'event_time', 'delivery_area'];

    public const MAX_GUESTS = 500;
    public const MAX_BUDGET = 100000;

    /** Lists the AI may choose from (also shown in the editable filters). */
    public function context(string $lang): array
    {
        return [
            'today' => $this->today()->toDateString(),
            'event_types' => EventType::where('is_active', true)->orderBy('id')->pluck('slug')->all(),
            'categories' => Category::where('is_active', true)->orderBy('sort_order')->pluck('slug')->all(),
            'areas' => array_column($this->areas(), 'area'),
            'lang' => $lang === 'ar' ? 'Arabic' : 'English',
        ];
    }

    /** Delivery areas served by at least one active, approved provider. */
    public function areas(): array
    {
        $areas = [];
        foreach (User::publicVendors()->whereNotNull('delivery_zones')->pluck('delivery_zones') as $zones) {
            foreach ($zones ?? [] as $zone) {
                $key = mb_strtolower(trim($zone['area'] ?? ''));
                if ($key !== '' && ! isset($areas[$key])) {
                    $areas[$key] = ['area' => trim($zone['area']), 'area_ar' => $zone['area_ar'] ?? null];
                }
            }
        }
        ksort($areas);

        return array_values($areas);
    }

    /** Keeps only valid values; unknown or impossible values become null / are removed. */
    public function normalize(array $raw): array
    {
        $eventTypes = EventType::where('is_active', true)->pluck('slug')->all();
        $categories = Category::where('is_active', true)->pluck('slug')->all();
        $areaMap = collect($this->areas())->keyBy(fn ($a) => mb_strtolower($a['area']));

        $date = $this->validDate($raw['event_date'] ?? null);
        $time = is_string($raw['event_time'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw['event_time']) ? $raw['event_time'] : null;
        $end = is_string($raw['event_end_time'] ?? null) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw['event_end_time']) ? $raw['event_end_time'] : null;
        $end = $end !== null && $time !== null && $end > $time ? $end : null; // optional; must come after the start
        $guests = is_numeric($raw['guest_count'] ?? null) ? (int) $raw['guest_count'] : null;
        $budget = is_numeric($raw['budget'] ?? null) ? round((float) $raw['budget'], 3) : null;
        $area = $areaMap->get(mb_strtolower(trim((string) ($raw['delivery_area'] ?? ''))))['area'] ?? null;

        $chosen = array_values(array_unique(array_filter((array) ($raw['categories'] ?? []), fn ($c) => in_array($c, $categories, true))));

        $requirements = [];
        foreach ((array) ($raw['requirements'] ?? []) as $row) {
            $slug = $row['category'] ?? null;
            $details = trim(mb_substr((string) ($row['details'] ?? ''), 0, 500));
            if (in_array($slug, $categories, true) && $details !== '') {
                $requirements[] = ['category' => $slug, 'details' => $details];
            }
        }

        return [
            'event_type' => in_array($raw['event_type'] ?? null, $eventTypes, true) ? $raw['event_type'] : null,
            'guest_count' => $guests !== null && $guests >= 1 && $guests <= self::MAX_GUESTS ? $guests : null,
            'budget' => $budget !== null && $budget > 0 && $budget <= self::MAX_BUDGET ? $budget : null,
            'event_date' => $date,
            'event_time' => $time,
            'event_end_time' => $end,
            'delivery_area' => $area,
            'event_address' => $this->text($raw['event_address'] ?? null, 500),
            'categories' => $chosen,
            'requirements' => $requirements,
            'theme' => $this->text($raw['theme'] ?? null, 200),
        ];
    }

    /** Required fields that are still empty. */
    public function missing(array $filters): array
    {
        $missing = array_values(array_filter(self::REQUIRED, fn ($field) => empty($filters[$field])));
        if (empty($filters['categories'])) {
            $missing[] = 'categories';
        }

        return $missing;
    }

    /** Short questions for missing fields; the AI's own wording is used when it gave one. */
    public function questions(array $missing, array $aiQuestions, string $lang): array
    {
        $byField = collect($aiQuestions)
            ->filter(fn ($q) => is_array($q) && in_array($q['field'] ?? null, $missing, true) && trim((string) ($q['question'] ?? '')) !== '')
            ->keyBy('field');

        return array_map(fn ($field) => [
            'field' => $field,
            'question' => trim((string) ($byField[$field]['question'] ?? __('planner.questions.'.$field, [], $lang))),
        ], $missing);
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('fiesta.timezone'))->startOfDay();
    }

    private function validDate(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $value, config('fiesta.timezone'))->startOfDay();
        } catch (\Throwable) {
            return null;
        }
        // Past dates and dates more than a year ahead are not accepted.
        return $date->format('Y-m-d') === $value && $date->gte($this->today()) && $date->lte($this->today()->addYear()) ? $value : null;
    }

    private function text(mixed $value, int $max): ?string
    {
        $value = is_string($value) ? trim(strip_tags($value)) : '';

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
