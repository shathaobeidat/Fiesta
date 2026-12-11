<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Catalog\ServiceCardResource;
use App\Services\Booking\AvailabilityService;
use App\Services\Planner\PlannerCatalog;
use App\Services\Planner\PlannerRequirements;
use App\Services\Planner\PlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * AI Planner API (customers only). Prices are never accepted from the browser:
 * the page sends requirements and service ids/quantities, the backend computes the rest.
 */
class PlannerController extends Controller
{
    public function __construct(
        private readonly PlannerService $planner,
        private readonly PlannerRequirements $requirements,
        private readonly PlannerCatalog $catalog,
    ) {}

    /** GET /api/planner/options — lists for the editable requirements (occasions come from /event-types). */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'areas' => $this->requirements->areas(),
            'required' => PlannerRequirements::REQUIRED,
            'today' => $this->requirements->today()->toDateString(),
            'working_hours' => AvailabilityService::hours(), // bookings start within these hours
        ]]);
    }

    /** POST /api/planner/analyze { text, lang } — the customer's description → structured requirements. */
    public function analyze(Request $request): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'min:5', 'max:2000'],
            'lang' => ['nullable', 'in:en,ar'],
        ]);

        return response()->json(['data' => $this->planner->analyze(trim($data['text']), $data['lang'] ?? 'en')]);
    }

    /** POST /api/planner/generate { filters, lang } — three packages from real, available services. */
    public function generate(Request $request): JsonResponse
    {
        $filters = $this->filters($request);

        return response()->json(['data' => $this->planner->generate($filters, $request->input('lang') === 'ar' ? 'ar' : 'en')]);
    }

    /**
     * POST /api/planner/services { filters, category?, exclude? }
     * Replacement options (one category, same occasion) or, without a category, every available service to add.
     */
    public function services(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $extra = $request->validate([
            'category' => ['nullable', 'string', 'exists:categories,slug'],
            'exclude' => ['nullable', 'array', 'max:20'],
            'exclude.*' => ['integer'],
        ]);
        $category = $extra['category'] ?? null;
        $exclude = array_map('intval', $extra['exclude'] ?? []);

        $groups = $this->catalog->candidates($filters, $category ? [$category] : null, matchOccasion: $category !== null);

        $data = [];
        foreach ($groups as $slug => $candidates) {
            foreach ($candidates as $c) {
                if (in_array($c['service']->id, $exclude, true)) {
                    continue;
                }
                $data[] = [
                    'service' => (new ServiceCardResource($c['service']))->resolve(),
                    'description' => $c['service']->description,
                    'description_ar' => $c['service']->description_ar,
                    'category' => $slug,
                    'provider_id' => $c['service']->vendor_id,
                    'quantity' => $c['quantity'],
                    'pricing_method' => $c['service']->pricing_method,
                    'price' => $c['line']['quote']['subtotal'],
                    'start_time' => $c['line']['slot']['start'],
                    'end_time' => $c['line']['slot']['end'],
                ];
            }
        }

        return response()->json(['data' => $data]);
    }

    /** POST /api/planner/quote { filters, level, items, explanation? } — re-price a customised package (no AI). */
    public function quote(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $data = $this->selection($request);

        return response()->json(['data' => $this->planner->quote($filters, $data['items'], $data['level'], $data['explanation'] ?? null)]);
    }

    /** POST /api/planner/cart { filters, level, items, explanation?, prompt? } — the package becomes one bag line. */
    public function addToCart(Request $request): JsonResponse
    {
        $filters = $this->filters($request);
        $data = $this->selection($request);
        $extra = $request->validate(['prompt' => ['nullable', 'string', 'max:2000']]);

        $item = $this->planner->addToCart($request->user(), $filters, $data['items'], $data['level'], $data['explanation'] ?? null, $extra['prompt'] ?? null);

        return response()->json([
            'message' => 'Package added to your bag.',
            'data' => ['cart_item_id' => $item->id, 'cart_count' => $request->user()->cartItems()->count()],
        ], 201);
    }

    // ---------------------------------------------------------------------

    /** Validates the requirements and checks them again against the real lists (occasions, areas, categories). */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'filters' => ['required', 'array'],
            'filters.event_type' => ['required', 'string'],
            'filters.guest_count' => ['required', 'integer', 'min:1', 'max:'.PlannerRequirements::MAX_GUESTS],
            'filters.budget' => ['required', 'numeric', 'gt:0', 'max:'.PlannerRequirements::MAX_BUDGET],
            'filters.event_date' => ['required', 'date_format:Y-m-d'],
            'filters.event_time' => ['required', 'date_format:H:i'],
            'filters.event_end_time' => ['nullable', 'date_format:H:i', 'after:filters.event_time'],
            'filters.delivery_area' => ['required', 'string', 'max:150'],
            'filters.event_address' => ['nullable', 'string', 'max:500'],
            'filters.categories' => ['required', 'array', 'min:1', 'max:8'],
            'filters.categories.*' => ['string'],
            'filters.requirements' => ['nullable', 'array', 'max:20'],
            'filters.requirements.*.category' => ['required', 'string'],
            'filters.requirements.*.details' => ['required', 'string', 'max:500'],
            'filters.theme' => ['nullable', 'string', 'max:200'],
            'lang' => ['nullable', 'in:en,ar'],
        ]);

        $filters = $this->requirements->normalize($data['filters']);
        $missing = $this->requirements->missing($filters);
        if ($missing !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                array_map(fn ($f) => "filters.$f", $missing),
                __('This value is missing or not supported. Please check it.')
            ));
        }

        return $filters;
    }

    private function selection(Request $request): array
    {
        return $request->validate([
            'level' => ['required', 'in:basic,medium,premium'],
            'items' => ['required', 'array', 'min:1', 'max:12'],
            'items.*.service_id' => ['required', 'integer'],
            'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'explanation' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}
