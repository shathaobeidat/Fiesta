<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\PackageCartRequest;
use App\Http\Resources\Catalog\PackageResource;
use App\Models\Package;
use App\Models\Service;
use App\Services\Booking\PackageCartService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Curated packages. A package is only shown when every service in it
 * is currently bookable AND still has its genuine price (the service price equals
 * the package's original price), so a customer never sees a package they cannot book
 * or a saving that is not real.
 */
class PackageController extends Controller
{
    /** GET /api/packages?event_type=slug */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate(['event_type' => ['nullable', 'string', 'exists:event_types,slug']]);

        $packages = $this->query()
            ->when($data['event_type'] ?? null, fn (Builder $q, $slug) => $q->whereHas('eventType', fn ($e) => $e->where('slug', $slug)))
            ->orderBy('id')
            ->get();

        return PackageResource::collection($packages);
    }

    /** GET /api/packages/{id} */
    public function show(int $id): PackageResource
    {
        return new PackageResource($this->query()->findOrFail($id));
    }

    /**
     * POST /api/packages/{id}/schedule { event_date, event_time, delivery_area }
     * Preview before adding to the bag: the time chosen for each service, prices, delivery and total.
     */
    public function schedule(PackageCartRequest $request, PackageCartService $packages, int $id): JsonResponse
    {
        $quote = $packages->quote($this->query()->findOrFail($id), $request->validated());

        return response()->json(['data' => $packages->present($quote)]);
    }

    private function query(): Builder
    {
        $bookableIds = Service::bookable()->select('id');

        return Package::curated()
            ->has('items')
            ->whereDoesntHave('items', fn (Builder $q) => $q->whereNotIn('service_id', $bookableIds))
            ->whereDoesntHave('items', fn (Builder $q) => $q->whereHas('service', fn (Builder $s) => $s->whereColumn('services.price', '<>', 'package_items.original_price')))
            ->with([
                'eventType',
                'items.service' => fn ($q) => $q->with(['category', 'vendor'])->withAvg('reviews', 'rating')->withCount('reviews'),
            ]);
    }
}
