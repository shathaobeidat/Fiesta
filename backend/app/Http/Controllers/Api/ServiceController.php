<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\QuoteRequest;
use App\Http\Requests\Catalog\ServiceIndexRequest;
use App\Http\Resources\Catalog\ServiceCardResource;
use App\Http\Resources\Catalog\ServiceDetailResource;
use App\Models\Service;
use App\Services\Booking\AvailabilityService;
use App\Services\Booking\PricingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public service catalog. Only "bookable" services are visible
 * (active service, active category, active approved provider).
 */
class ServiceController extends Controller
{
    /** GET /api/services — search, filter, sort, paginate. */
    public function index(ServiceIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $query = Service::bookable()
            ->with(['category', 'vendor'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews');

        if (! empty($filters['q'])) {
            $term = '%'.addcslashes($filters['q'], '%_\\').'%';
            $query->where(fn (Builder $q) => $q
                ->where('name', 'like', $term)
                ->orWhere('name_ar', 'like', $term)
                ->orWhere('description', 'like', $term)
                ->orWhere('description_ar', 'like', $term)
                ->orWhereHas('vendor', fn (Builder $v) => $v
                    ->where('business_name', 'like', $term)
                    ->orWhere('business_name_ar', 'like', $term)));
        }

        if (! empty($filters['category'])) {
            $query->whereHas('category', fn (Builder $q) => $q->where('slug', $filters['category']));
        }

        if (! empty($filters['event_type'])) {
            $query->whereHas('eventTypes', fn (Builder $q) => $q->where('slug', $filters['event_type']));
        }

        if (isset($filters['min_price'])) {
            $query->where('price', '>=', $filters['min_price']);
        }

        if (isset($filters['max_price'])) {
            $query->where('price', '<=', $filters['max_price']);
        }

        match ($filters['sort'] ?? 'recommended') {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'rating' => $query->orderByDesc('reviews_avg_rating')->orderByDesc('reviews_count'),
            // Most recently added first (the homepage "Featured Services" strip).
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            default => $query->orderBy('category_id')->orderBy('id'),
        };

        if (! empty($filters['all'])) {
            return ServiceCardResource::collection($query->get());
        }

        return ServiceCardResource::collection(
            $query->paginate($filters['per_page'] ?? 12)->withQueryString()
        );
    }

    /** GET /api/services/{id} */
    public function show(int $id): ServiceDetailResource
    {
        $service = Service::bookable()
            ->with([
                'category', 'vendor', 'rule',
                // Only occasions still offered on the site (a hidden occasion is not listed as "Suitable for").
                'eventTypes' => fn ($q) => $q->where('is_active', true),
                'reviews' => fn ($q) => $q->with('customer')->latest()->limit(10),
            ])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->findOrFail($id);

        return new ServiceDetailResource($service);
    }

    /** GET /api/services/{id}/availability?date=YYYY-MM-DD — slots of one day. */
    public function availability(Request $request, int $id, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $service = Service::bookable()->with('rule')->findOrFail($id);

        return response()->json(['data' => $availability->forDate(
            $service,
            CarbonImmutable::createFromFormat('Y-m-d', $data['date'], config('fiesta.timezone'))
        )]);
    }

    /** GET /api/services/{id}/availability/month?month=YYYY-MM — calendar overview. */
    public function availabilityMonth(Request $request, int $id, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $service = Service::bookable()->with('rule')->findOrFail($id);

        return response()->json(['data' => $availability->forMonth(
            $service,
            CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01', config('fiesta.timezone'))
        )]);
    }

    /**
     * GET /api/availability/month?month=YYYY-MM&service_ids[]=1&service_ids[]=2 — the checkout
     * calendar for every service in the bag: a day is bookable only when ALL of them can be booked
     * (blocked dates, monthly blocks, notice and limits come from each service's own provider).
     * The reason is the first service's reason that day.
     */
    public function availabilityCombined(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'service_ids' => ['required', 'array', 'min:1', 'max:30'],
            'service_ids.*' => ['integer', 'distinct'],
        ]);
        $month = CarbonImmutable::createFromFormat('Y-m-d', $data['month'].'-01', config('fiesta.timezone'));
        $services = Service::bookable()->with(['rule', 'vendor'])->whereIn('id', $data['service_ids'])->get();

        $days = [];
        foreach ($services as $service) {
            foreach ($availability->forMonth($service, $month)['days'] as $day) {
                $entry = $days[$day['date']] ?? ['date' => $day['date'], 'bookable' => true, 'reason' => null];
                if (! $day['bookable'] && $entry['bookable']) {
                    $entry = ['date' => $day['date'], 'bookable' => false, 'reason' => $day['reason']];
                }
                $days[$day['date']] = $entry;
            }
        }

        return response()->json(['data' => ['month' => $month->format('Y-m'), 'days' => array_values($days)]]);
    }

    /** POST /api/services/{id}/quote — server-side price for the customer's choices. */
    public function quote(QuoteRequest $request, int $id, PricingService $pricing): JsonResponse
    {
        $service = Service::bookable()->with(['rule', 'vendor'])->findOrFail($id);

        return response()->json(['data' => $pricing->quote($service, $request->validated())]);
    }
}
