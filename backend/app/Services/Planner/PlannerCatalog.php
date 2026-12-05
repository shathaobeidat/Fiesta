<?php

namespace App\Services\Planner;

use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Service;
use App\Services\Booking\PackageCartService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * What the planner may offer for one event, decided by code only:
 * a service is a candidate when it is bookable, serves the event's area, has a free slot
 * on the event day at or before the event time (provider and service limits included),
 * and still has its real current price.
 *
 * Prices and times come from the same code as packages in the bag (PackageCartService),
 * so the planner, the bag and checkout always agree.
 */
class PlannerCatalog
{
    public function __construct(private readonly PackageCartService $packages) {}

    /**
     * Available services for the event, grouped by category slug.
     *
     * @param  array|null  $onlyCategories  category slugs (null = every category)
     * @param  bool  $matchOccasion  only services offered for this occasion
     * @return array<string, list<array{service: Service, quantity: int, line: array}>>
     */
    public function candidates(array $filters, ?array $onlyCategories = null, bool $matchOccasion = true): array
    {
        $services = Service::bookable()
            ->with(['category', 'vendor', 'rule'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->when($onlyCategories !== null, fn ($q) => $q->whereHas('category', fn ($c) => $c->whereIn('slug', $onlyCategories)))
            ->when($matchOccasion && ! empty($filters['event_type']), fn ($q) => $q->whereHas('eventTypes', fn ($e) => $e->where('slug', $filters['event_type'])))
            ->orderBy('id')
            ->get();

        $result = [];
        foreach ($services as $service) {
            $quantity = $this->quantity($service, (int) $filters['guest_count']);
            try {
                $quote = $this->quote($filters, [[$service, $quantity]]);
            } catch (ValidationException) {
                continue; // not available for this event (area, date, time or limits)
            }
            $result[$service->category->slug][] = ['service' => $service, 'quantity' => $quantity, 'line' => $quote['lines'][0]];
        }

        return $result;
    }

    /**
     * Prices and schedules a selection of services as one package (no discount: AI packages
     * use the services' own prices). Throws a readable ValidationException if it cannot be booked.
     *
     * @param  list<array{0: Service, 1: int}>  $selection  [service, quantity] pairs
     */
    public function quote(array $filters, array $selection): array
    {
        return $this->packages->quote($this->virtualPackage($selection), [
            'event_date' => $filters['event_date'],
            'event_time' => $filters['event_time'],
            'delivery_area' => $filters['delivery_area'],
        ]);
    }

    /**
     * Quantity used for a service. per_person follows the guest count; fixed and package are one booking;
     * per_item and duration use the requested quantity (e.g. chosen by the AI) within the provider's limits,
     * or a sensible default.
     */
    public function quantity(Service $service, int $guests, ?int $requested = null): int
    {
        $min = (int) ($service->rule?->min_quantity ?? 1);
        $max = (int) ($service->rule?->max_quantity ?? max($min, 1));
        $clamp = fn (int $value) => max($min, min($max, $value));

        return match ($service->pricing_method) {
            'per_person' => $clamp($guests),
            'per_item' => $clamp($requested ?? $guests),
            'duration' => $clamp($requested ?? $min),
            default => 1, // fixed, package
        };
    }

    /** Loads the services of a selection the customer sent (ids + quantities), keeping only bookable ones. */
    public function resolve(array $items, int $guests): array
    {
        $ids = array_map(fn ($i) => (int) $i['service_id'], $items);
        if (count($ids) !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['items' => __('Each service can be added only once.')]);
        }

        $services = Service::bookable()->with(['category', 'vendor', 'rule'])->withAvg('reviews', 'rating')->withCount('reviews')
            ->whereIn('id', $ids)->get()->keyBy('id');

        return array_map(function ($item) use ($services, $guests) {
            $service = $services->get((int) $item['service_id']);
            if (! $service) {
                throw ValidationException::withMessages(['items' => __('One of the services is no longer available.')]);
            }

            return [$service, $this->quantity($service, $guests, isset($item['quantity']) ? (int) $item['quantity'] : null)];
        }, $items);
    }

    /** An unsaved package whose items are the selection (same pricing code as real packages). */
    private function virtualPackage(array $selection): Package
    {
        $items = new Collection;
        foreach ($selection as [$service, $quantity]) {
            $item = new PackageItem([
                'service_id' => $service->id,
                'quantity' => $quantity,
                'original_price' => $service->price,
                'agreed_price' => $service->price, // no discount on AI packages
                'provider_discount_share' => 0,
            ]);
            $item->setRelation('service', $service);
            $items->push($item);
        }

        $package = new Package(['type' => Package::TYPE_AI, 'name' => 'Planner package', 'price' => 0]);
        $package->setRelation('items', $items);

        return $package;
    }
}
