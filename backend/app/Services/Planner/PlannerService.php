<?php

namespace App\Services\Planner;

use App\Http\Resources\Catalog\ServiceCardResource;
use App\Models\CartItem;
use App\Models\EventType;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * AI Planner flow (approved spec 9.x):
 *   analyze  → structured, editable requirements + short questions for what is missing
 *   generate → three packages (basic / medium / premium) from real, available services
 *   quote    → re-price a customised package (code only, no AI)
 *   addToCart→ save the customised package as the customer's private AI package, as ONE bag line
 *
 * The AI only reads text and picks service ids; every price, time and total is computed here.
 * If the AI is unavailable, code-only rules take over so the customer never sees an error.
 */
class PlannerService
{
    public const LEVELS = ['basic', 'medium', 'premium'];

    public function __construct(
        private readonly PlannerAi $ai,
        private readonly PlannerRequirements $requirements,
        private readonly PlannerCatalog $catalog,
        private readonly PlannerTextRules $rules,
    ) {}

    // ---------------------------------------------------------------------
    // 1. Analyze the customer's description
    // ---------------------------------------------------------------------

    public function analyze(string $text, string $lang): array
    {
        $source = 'ai';
        try {
            $raw = $this->ai->analyze($text, $this->requirements->context($lang));
        } catch (PlannerAiUnavailable) {
            // No AI: Fiesta's own text reader fills what is clearly written; the customer completes the rest.
            $raw = $this->rules->extract($text);
            $source = 'rules';
        }

        $filters = $this->requirements->normalize($raw);
        $missing = $this->requirements->missing($filters);

        return [
            'filters' => $filters,
            'missing' => $missing,
            'questions' => $this->requirements->questions($missing, $raw['questions'] ?? [], $lang),
            'source' => $source,
        ];
    }

    // ---------------------------------------------------------------------
    // 2. Generate Basic / Medium / Premium
    // ---------------------------------------------------------------------

    public function generate(array $filters, string $lang): array
    {
        $candidates = $this->catalog->candidates($filters, $filters['categories']);
        $covered = array_values(array_filter($filters['categories'], fn ($slug) => ! empty($candidates[$slug])));
        $unavailable = array_values(array_diff($filters['categories'], $covered));

        if ($covered === []) {
            throw ValidationException::withMessages([
                'categories' => __('No requested service is available for this date, time and area. Please change the date, time or area.'),
            ]);
        }

        $source = 'ai';
        try {
            $selections = $this->selectionsFromAi($filters, $candidates, $covered, $lang);
        } catch (PlannerAiUnavailable) {
            $selections = $this->selectionsByRules($candidates, $covered, $filters, $lang);
            $source = 'rules';
        }

        // Price every selection; a selection that cannot be booked as a whole is rebuilt by rules.
        $packages = [];
        foreach ($selections as $level => $selection) {
            try {
                $quote = $this->catalog->quote($filters, $selection['items']);
            } catch (ValidationException) {
                $selection = $this->selectionsByRules($candidates, $covered, $filters, $lang)[$level];
                try {
                    $quote = $this->catalog->quote($filters, $selection['items']);
                } catch (ValidationException) {
                    continue;
                }
            }
            $packages[] = ['quote' => $quote, 'explanation' => $selection['explanation']];
        }

        if ($packages === []) {
            throw ValidationException::withMessages(['categories' => __('These services cannot be booked together on this date. Please change the date or time.')]);
        }

        // Levels always go from the lowest to the highest total (spec: the packages differ by price).
        usort($packages, fn ($a, $b) => Money::toFils($a['quote']['totals']['total']) <=> Money::toFils($b['quote']['totals']['total']));
        $levels = count($packages) === 3 ? self::LEVELS : array_slice(self::LEVELS, 0, count($packages));

        return [
            'packages' => array_map(fn ($p, $level) => $this->present($p['quote'], $filters, $level, $p['explanation']), $packages, $levels),
            'unavailable_categories' => $unavailable,
            'source' => $source,
        ];
    }

    /** The AI picks from the candidates; anything invalid is replaced by the rule choice for that category. */
    private function selectionsFromAi(array $filters, array $candidates, array $covered, string $lang): array
    {
        $brief = [
            'occasion' => $filters['event_type'],
            'guests' => $filters['guest_count'],
            'budget_jod' => $filters['budget'],
            'hours' => $filters['event_end_time'] ? $filters['event_time'].'-'.$filters['event_end_time'] : null,
            'theme' => $filters['theme'],
            'categories' => $covered,
            'details' => $filters['requirements'],
            'lang' => $lang === 'ar' ? 'Arabic' : 'English',
        ];

        $list = [];
        foreach ($covered as $slug) {
            foreach ($candidates[$slug] as $c) {
                $s = $c['service'];
                $list[$slug][] = [
                    'service_id' => $s->id,
                    'name' => $s->name,
                    'provider' => $s->vendor->business_name,
                    'description' => mb_substr((string) $s->description, 0, 220),
                    'rating' => $s->reviews_avg_rating ? round((float) $s->reviews_avg_rating, 1) : null,
                    'pricing_method' => $s->pricing_method,
                    'unit' => $s->pricing_unit,
                    'unit_price_jod' => $c['line']['quote']['unit_price'],
                    'default_quantity' => $c['quantity'],
                    'min_quantity' => (int) ($s->rule?->min_quantity ?? 1),
                    'max_quantity' => (int) ($s->rule?->max_quantity ?? 1),
                    'total_jod_for_default_quantity' => $c['line']['quote']['subtotal'],
                ];
            }
        }

        $answer = $this->ai->choose($brief, $list);
        $rules = $this->selectionsByRules($candidates, $covered, $filters, $lang);

        $selections = [];
        foreach (self::LEVELS as $level) {
            $chosen = collect($answer['packages'] ?? [])->firstWhere('level', $level);
            $byCategory = [];
            foreach ((array) ($chosen['services'] ?? []) as $pick) {
                foreach ($covered as $slug) {
                    $match = collect($candidates[$slug])->first(fn ($c) => $c['service']->id === (int) ($pick['service_id'] ?? 0));
                    if ($match && ! isset($byCategory[$slug])) {
                        $byCategory[$slug] = [$match['service'], $this->catalog->quantity($match['service'], (int) $filters['guest_count'], (int) ($pick['quantity'] ?? 0) ?: null)];
                    }
                }
            }
            // Every covered category must be present: fill gaps with the rule choice (the AI may not invent or skip).
            foreach ($covered as $i => $slug) {
                $byCategory[$slug] ??= $rules[$level]['items'][$i];
            }
            $items = array_map(fn ($slug) => $byCategory[$slug], $covered);
            $explanation = trim((string) ($chosen['explanation'] ?? ''));

            $selections[$level] = [
                'items' => $items,
                'explanation' => $explanation !== '' ? mb_substr($explanation, 0, 800) : $this->explain($items, $filters, $lang),
            ];
        }

        return $selections;
    }

    /** Code-only choice: cheapest, middle and most expensive candidate in each category. */
    private function selectionsByRules(array $candidates, array $covered, array $filters, string $lang): array
    {
        $selections = [];
        foreach (self::LEVELS as $index => $level) {
            $items = [];
            foreach ($covered as $slug) {
                $sorted = collect($candidates[$slug])->sortBy(fn ($c) => Money::toFils($c['line']['quote']['subtotal']))->values();
                $pick = match ($index) {
                    0 => $sorted->first(),
                    2 => $sorted->last(),
                    default => $sorted[intdiv($sorted->count() - 1, 2)],
                };
                $items[] = [$pick['service'], $pick['quantity']];
            }
            $selections[$level] = ['items' => $items, 'explanation' => $this->explain($items, $filters, $lang)];
        }

        return $selections;
    }

    private function explain(array $items, array $filters, string $lang): string
    {
        $names = array_map(fn ($i) => $lang === 'ar' ? ($i[0]->name_ar ?: $i[0]->name) : $i[0]->name, $items);
        $last = array_pop($names);
        $list = $names ? implode('، ', $names).' '.__('planner.and', [], $lang).' '.$last : $last;
        if ($lang !== 'ar') {
            $list = str_replace('، ', ', ', $list);
        }

        return __('planner.explanation', ['services' => $list, 'guests' => $filters['guest_count']], $lang);
    }

    // ---------------------------------------------------------------------
    // 3. Customised package: re-price (no AI)
    // ---------------------------------------------------------------------

    public function quote(array $filters, array $items, string $level, ?string $explanation = null): array
    {
        $quote = $this->catalog->quote($filters, $this->catalog->resolve($items, (int) $filters['guest_count']));

        return $this->present($quote, $filters, $level, $explanation !== null ? trim(strip_tags($explanation)) : null);
    }

    // ---------------------------------------------------------------------
    // 4. Add the customised package to the bag (one line)
    // ---------------------------------------------------------------------

    public function addToCart(User $customer, array $filters, array $items, string $level, ?string $explanation, ?string $prompt): CartItem
    {
        $explanation = $explanation !== null ? trim(strip_tags($explanation)) : null;
        $prompt = $prompt !== null ? trim(strip_tags($prompt)) : null;
        if (empty($filters['event_address'])) {
            throw ValidationException::withMessages(['event_address' => __('Please add the event address before adding the package to your bag.')]);
        }

        $selection = $this->catalog->resolve($items, (int) $filters['guest_count']);
        $quote = $this->catalog->quote($filters, $selection); // throws if anything cannot be booked
        $eventType = EventType::where('slug', $filters['event_type'])->first();
        $levelName = ucfirst($level);

        return DB::transaction(function () use ($customer, $filters, $selection, $quote, $eventType, $level, $levelName, $explanation, $prompt) {
            $package = new Package([
                'type' => Package::TYPE_AI,
                'created_by_user_id' => $customer->id,
                'customer_id' => $customer->id,
                'name' => __('planner.package_name', ['occasion' => $eventType?->name ?? 'Celebration', 'level' => $levelName], 'en'),
                'name_ar' => __('planner.package_name', ['occasion' => $eventType?->name_ar ?? 'احتفال', 'level' => $levelName], 'ar'),
                'description' => $explanation,
                'image_url' => $selection[0][0]->images[0] ?? null,
                'event_type_id' => $eventType?->id,
                'event_date' => $filters['event_date'],
                'guest_count' => $filters['guest_count'],
                'budget' => $filters['budget'],
                'level' => $level,
                'price' => Money::format(Money::toFils($quote['totals']['package_price'])),
                // What the customer asked and what the planner understood (private to this customer).
                'planner_details' => ['prompt' => $prompt, 'filters' => $filters, 'explanation' => $explanation],
            ]);
            $package->is_active = true;
            $package->save();

            foreach ($selection as [$service, $quantity]) {
                PackageItem::create([
                    'package_id' => $package->id,
                    'service_id' => $service->id,
                    'quantity' => $quantity,
                    'original_price' => $service->price,
                    'agreed_price' => $service->price,
                    'provider_discount_share' => 0,
                ]);
            }

            return $customer->cartItems()->create([
                'item_type' => 'package',
                'package_id' => $package->id,
                'event_date' => $filters['event_date'],
                'start_time' => $filters['event_time'].':00',
                'quantity' => 1,
                'guest_count' => $filters['guest_count'],
                'delivery_area' => $filters['delivery_area'],
                'event_address' => $filters['event_address'],
                'notes' => $filters['theme'] ? 'Theme: '.$filters['theme'] : null,
            ]);
        });
    }

    // ---------------------------------------------------------------------

    /** A package as the planner page shows it. `items` is what the page sends back to re-price or add to the bag. */
    private function present(array $quote, array $filters, string $level, ?string $explanation): array
    {
        $totalFils = Money::toFils($quote['totals']['total']);
        $budgetFils = Money::toFils($filters['budget']);
        $difference = $totalFils - $budgetFils;

        return [
            'level' => $level,
            'services' => array_map(fn ($line) => [
                'service' => (new ServiceCardResource($line['service']))->resolve(),
                'description' => $line['service']->description,
                'description_ar' => $line['service']->description_ar,
                'category' => $line['service']->category->slug,
                'provider_id' => $line['service']->vendor_id,
                'quantity' => $line['quote']['units'],
                'unit' => $line['service']->pricing_unit,
                'start_time' => $line['slot']['start'],
                'end_time' => $line['slot']['end'],
                'price' => $line['quote']['subtotal'],
                'delivery_fee' => $line['quote']['delivery_fee'],
            ], $quote['lines']),
            'items' => array_map(fn ($line) => ['service_id' => $line['service']->id, 'quantity' => $line['quote']['units']], $quote['lines']),
            'totals' => [
                'services' => $quote['totals']['package_price'],
                'delivery_fees' => $quote['totals']['delivery_fees'],
                'total' => $quote['totals']['total'],
                'currency' => config('fiesta.currency'),
            ],
            'budget' => [
                'amount' => Money::format($budgetFils),
                'difference' => Money::format(abs($difference)),
                'status' => match (true) {
                    abs($difference) <= max(1000, intdiv($budgetFils, 20)) => 'within', // within 5% (min 1 JOD)
                    $difference > 0 => 'over',
                    default => 'under',
                },
            ],
            'explanation' => $explanation,
        ];
    }
}
