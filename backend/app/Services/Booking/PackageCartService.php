<?php

namespace App\Services\Booking;

use App\Http\Resources\Catalog\ServiceCardResource;
use App\Models\CartItem;
use App\Models\Package;
use App\Models\Service;
use App\Models\User;
use App\Support\Localized;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * A package in the bag is ONE line; at checkout it becomes one booking per service
 * (approved 2026-12-04). This class prices and schedules the whole package.
 *
 * Scheduling (option A): the customer gives ONE event time. For each service the
 * provider's nearest free slot on the event day that starts AT OR BEFORE that time
 * is used. If a service has no such slot, the package cannot be added and the
 * customer is told which service is the problem.
 *
 * Provider limits are respected inside the package too: two services of the same
 * provider on the same day use two of that provider's daily/weekly places.
 *
 * Used for curated packages now and for AI Planner packages later (same rules).
 */
class PackageCartService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly AvailabilityService $availability,
    ) {}

    /** A curated package, or an AI package that belongs to this customer. */
    public function findPackage(int $packageId, User $customer): ?Package
    {
        return Package::query()
            ->whereKey($packageId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('type', Package::TYPE_FIESTA)
                ->orWhere(fn ($ai) => $ai->where('type', Package::TYPE_AI)->where('customer_id', $customer->id)))
            ->with(['items' => fn ($q) => $q->orderBy('id'), 'items.service.vendor', 'items.service.rule', 'items.service.category'])
            ->first();
    }

    /**
     * Prices and schedules every service of the package, or throws a readable error.
     *
     * @param  array{event_date:string, event_time:string, delivery_area:string}  $choices
     * @return array{lines: array, totals: array}
     */
    public function quote(Package $package, array $choices): array
    {
        $items = $package->items->sortBy('id')->values(); // stable order: the first service of a provider carries its delivery fee
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['package' => __('This package is no longer available.')]);
        }

        // Every service must still be bookable (active service, category and provider).
        $bookable = Service::bookable()->whereIn('id', $items->pluck('service_id'))->pluck('id');
        $missing = $items->first(fn ($item) => ! $bookable->contains($item->service_id));
        if ($missing) {
            throw ValidationException::withMessages([
                'package' => __('":service" is no longer available, so this package cannot be booked.', ['service' => Localized::name($missing->service)]),
            ]);
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $choices['event_date'], config('fiesta.timezone'))->startOfDay();
        $eventTime = substr($choices['event_time'], 0, 5);

        $lines = [];
        $deliveryCharged = []; // vendor_id => true once that provider's delivery fee is counted
        $placesUsed = [];      // vendor_id => places this package already takes that day/week

        foreach ($items as $item) {
            $service = $item->service;
            $vendorId = $service->vendor_id;

            $quote = $this->pricing->quotePackageItem($item, $choices['delivery_area'], ! isset($deliveryCharged[$vendorId]));
            $slot = $this->pickSlot($service, $date, $eventTime, $placesUsed[$vendorId] ?? 0);

            $deliveryCharged[$vendorId] = true;
            $placesUsed[$vendorId] = ($placesUsed[$vendorId] ?? 0) + 1;

            $lines[] = ['item' => $item, 'service' => $service, 'quote' => $quote, 'slot' => $slot];
        }

        $sum = fn (string $key) => array_sum(array_map(fn ($l) => Money::toFils($l['quote'][$key]), $lines));

        return [
            'lines' => $lines,
            'totals' => [
                'original_total' => Money::format($sum('subtotal')),
                'discount' => Money::format($sum('discount_amount')),
                'package_price' => Money::format($sum('subtotal') - $sum('discount_amount')),
                'delivery_fees' => Money::format($sum('delivery_fee')),
                'total' => Money::format($sum('total')),
                'currency' => config('fiesta.currency'),
            ],
        ];
    }

    /** The quote as the customer sees it: each service with its time and price, then the totals. */
    public function present(array $quote): array
    {
        return [
            'services' => array_map(fn ($line) => [
                'service' => (new ServiceCardResource($line['service']))->resolve(),
                'start_time' => $line['slot']['start'],
                'end_time' => $line['slot']['end'],
                'quantity' => $line['quote']['units'],
                'original_unit_price' => $line['quote']['unit_price'],
                'package_unit_price' => $line['quote']['package_unit_price'],
                'original_amount' => $line['quote']['subtotal'],
                'discount' => $line['quote']['discount_amount'],
                'delivery_fee' => $line['quote']['delivery_fee'],
                'total' => $line['quote']['total'],
            ], $quote['lines']),
            'totals' => $quote['totals'],
        ];
    }

    /** Live status of a package line for the bag page (never throws). */
    public function describe(CartItem $item, User $customer): array
    {
        $package = $this->findPackage((int) $item->package_id, $customer);

        if (! $package) {
            return ['available' => false, 'problem' => __('This package is no longer available.'), 'package' => null, 'quote' => null];
        }

        try {
            return ['available' => true, 'problem' => null, 'package' => $package, 'quote' => $this->quote($package, $this->choices($item))];
        } catch (ValidationException $e) {
            return ['available' => false, 'problem' => collect($e->errors())->flatten()->first(), 'package' => $package, 'quote' => null];
        }
    }

    public function choices(CartItem $item): array
    {
        return [
            'event_date' => $item->event_date->toDateString(),
            'event_time' => substr((string) $item->start_time, 0, 5),
            'delivery_area' => (string) $item->delivery_area,
        ];
    }

    /** Latest free slot of the day that starts at or before the event time. */
    public function pickSlot(Service $service, CarbonImmutable $date, string $eventTime, int $placesAlreadyUsed): array
    {
        $day = $this->availability->forDate($service, $date);

        $slot = $day['bookable']
            ? collect($day['slots'])->filter(fn ($s) => $s['available'] && $s['start'] <= $eventTime)->sortBy('start')->last()
            : null;

        // The provider's remaining places that day/week must also cover the earlier services of this package.
        $enoughPlaces = collect([$day['vendor_daily_remaining'], $day['vendor_weekly_remaining']])
            ->every(fn ($remaining) => $remaining === null || $remaining > $placesAlreadyUsed);

        if (! $slot || ! $enoughPlaces) {
            throw ValidationException::withMessages(['event_time' => $this->unavailableMessage($service, $date, $eventTime, $day, $enoughPlaces)]);
        }

        return ['start' => $slot['start'], 'end' => $slot['end']];
    }

    /**
     * Says why this service can't be scheduled for the event, in the customer's language,
     * with a readable date and time (e.g. "Friday 11 December", "10:00 PM").
     */
    private function unavailableMessage(Service $service, CarbonImmutable $date, string $eventTime, array $day, bool $enoughPlaces): string
    {
        $locale = app()->getLocale();
        $name = Localized::name($service);
        $when = $date->locale($locale)->translatedFormat('l j F');
        $time = fn (string $hm) => CarbonImmutable::createFromFormat('H:i', substr($hm, 0, 5))->locale($locale)->translatedFormat('g:i A');

        $reason = $enoughPlaces ? $day['reason'] : 'vendor_daily_limit_reached';

        return match ($reason) {
            'closed' => __('":service" is not offered on :weekday. It is available on :days.', [
                'service' => $name,
                'weekday' => $date->locale($locale)->translatedFormat('l'),
                'days' => $this->workingDays($service, $locale),
            ]),
            'too_soon' => __('":service" must be booked at least :period ahead. The earliest possible date is :earliest.', [
                'service' => $name,
                'period' => $this->daysLabel((int) ($service->rule?->advance_notice_days ?? 0), $locale),
                'earliest' => CarbonImmutable::parse($day['earliest_date'])->locale($locale)->translatedFormat('l j F'),
            ]),
            'past' => __('The event date has already passed. Please choose a future date.'),
            'blocked' => __('":service" is closed on :date. Please choose another date.', ['service' => $name, 'date' => $when]),
            null => __('":service" starts no earlier than :first on :date, after your event starts at :time. Please choose a later time or another date.', [
                'service' => $name,
                'date' => $when,
                'time' => $time($eventTime),
                'first' => $time(collect($day['slots'])->where('available', true)->sortBy('start')->first()['start'] ?? $eventTime),
            ]),
            default => __('":service" is fully booked on :date. Please choose another date.', ['service' => $name, 'date' => $when]),
        };
    }

    /** "1 day" / "3 days", or in Arabic "يوم واحد" / "يومين" / "3 أيام" / "11 يوماً". */
    private function daysLabel(int $n, string $locale): string
    {
        if ($locale !== 'ar') {
            return $n === 1 ? '1 day' : $n.' days';
        }

        return match (true) {
            $n === 1 => 'يوم واحد',
            $n === 2 => 'يومين',
            $n <= 10 => $n.' أيام',
            default => $n.' يوماً',
        };
    }

    /** The weekdays the service works, in week order (Saturday first), e.g. "Saturday – Thursday" or "Sunday, Tuesday". */
    private function workingDays(Service $service, string $locale): string
    {
        $order = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'];
        $days = collect($service->rule?->weekly_slots ?? [])->pluck('day')->unique()
            ->sortBy(fn ($d) => array_search($d, $order, true))->values();
        $label = fn (string $d) => CarbonImmutable::parse('next '.$d)->locale($locale)->translatedFormat('l');

        if ($days->isEmpty()) {
            return '—';
        }
        // A run of consecutive days reads better as a range.
        $positions = $days->map(fn ($d) => array_search($d, $order, true))->all();
        $consecutive = count($positions) > 2 && max($positions) - min($positions) === count($positions) - 1;

        return $consecutive
            ? $label($days->first()).' – '.$label($days->last())
            : $days->map($label)->implode($locale === 'ar' ? '، ' : ', ');
    }
}
