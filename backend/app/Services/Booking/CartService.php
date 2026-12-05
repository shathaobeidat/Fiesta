<?php

namespace App\Services\Booking;

use App\Models\CartItem;
use App\Models\Service;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Validates a bag line against the real service: price rules and choices (PricingService),
 * and - when the line already has a date and time - that the slot is free (AvailabilityService).
 *
 * Since 2026-12-04 services are added from the details page WITHOUT a date: the event date,
 * time, area and address are chosen once at Checkout, where every line is checked again.
 */
class CartService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly AvailabilityService $availability,
    ) {}

    /** Returns [service, quote, slot|null] or throws a validation error the customer can read. */
    public function validateLine(int $serviceId, array $choices): array
    {
        $service = Service::bookable()->with(['rule', 'vendor'])->find($serviceId);
        if (! $service) {
            throw ValidationException::withMessages(['service_id' => __('This service is no longer available.')]);
        }

        $quote = $this->pricing->quote($service, $choices);

        if (empty($choices['event_date'])) {
            return [$service, $quote, null]; // date and time come at Checkout
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $choices['event_date'], config('fiesta.timezone'));
        $day = $this->availability->forDate($service, $date);
        $slot = collect($day['slots'])->firstWhere('start', substr((string) $choices['start_time'], 0, 5)); // "16:00" or "16:00:00"

        if (! $day['bookable'] || ! $slot || ! $slot['available']) {
            throw ValidationException::withMessages([
                'start_time' => __('This date and time are no longer available. Please choose another slot.'),
            ]);
        }

        return [$service, $quote, $slot];
    }

    /** Live status of a saved line for the bag page (never throws). */
    public function describe(CartItem $item): array
    {
        try {
            [, $quote, $slot] = $this->validateLine($item->service_id, $this->choices($item));

            return ['available' => true, 'problem' => null, 'quote' => $quote, 'end_time' => $slot['end'] ?? null];
        } catch (ValidationException $e) {
            return ['available' => false, 'problem' => collect($e->errors())->flatten()->first(), 'quote' => null, 'end_time' => null];
        }
    }

    public function choices(CartItem $item): array
    {
        return [
            'event_date' => $item->event_date?->toDateString(),
            'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
            'quantity' => $item->quantity,
            'guest_count' => $item->guest_count,
            'options' => $item->options ?? [],
            'choices' => $item->choices ?? [],
            'delivery_area' => $item->delivery_area,
        ];
    }

    /**
     * Adds a service to the bag. If the same service is already there without a date and with the
     * same choices, add-ons and notes, its quantity grows instead of creating a duplicate line
     * (approved spec). Fixed-price services are not multiplied: the existing line stays as it is.
     *
     * @return array{0: CartItem, 1: bool} [line, merged]
     */
    public function add(User $customer, array $data): array
    {
        $fields = $this->lineFields($data);
        $this->validateLine($data['service_id'], $fields + ['delivery_area' => $data['delivery_area'] ?? null]);

        $existing = empty($fields['event_date']) ? $this->findSameLine($customer, $data['service_id'], $fields) : null;
        if (! $existing) {
            return [$customer->cartItems()->create($fields + ['item_type' => 'service', 'service_id' => $data['service_id']]), false];
        }

        $service = Service::with('rule')->findOrFail($data['service_id']);
        $merged = match ($service->pricing_method) {
            'per_person' => ['guest_count' => (int) $existing->guest_count + (int) ($fields['guest_count'] ?? 0)],
            'per_item', 'duration' => ['quantity' => (int) $existing->quantity + (int) ($fields['quantity'] ?? 1)],
            default => [], // fixed / package: one booking, nothing to add up
        };

        if ($merged !== []) {
            // The combined quantity must still respect the provider's limits.
            $this->validateLine($data['service_id'], array_merge($this->choices($existing), $merged));
            $existing->update($merged);
        }

        return [$existing->refresh(), true];
    }

    private function findSameLine(User $customer, int $serviceId, array $fields): ?CartItem
    {
        $normalize = function (?array $value): array {
            $value = $value ?? [];
            ksort($value);

            return array_is_list($value) ? array_values(array_unique(array_filter($value))) : array_filter($value, fn ($v) => $v !== null && $v !== '');
        };
        $sortList = fn (array $list) => tap($list, fn (&$l) => sort($l));

        return $customer->cartItems()
            ->where('item_type', 'service')
            ->where('service_id', $serviceId)
            ->whereNull('event_date')
            ->get()
            ->first(fn (CartItem $item) => $sortList($normalize($item->options)) === $sortList($normalize($fields['options']))
                && $normalize($item->choices) === $normalize($fields['choices'])
                && trim((string) $item->notes) === trim((string) ($fields['notes'] ?? '')));
    }

    /** The bag line fields from a validated request. */
    public function lineFields(array $data): array
    {
        $choices = array_filter((array) ($data['choices'] ?? []), fn ($v) => $v !== null && $v !== '');
        ksort($choices);
        $options = array_values(array_unique($data['options'] ?? []));
        sort($options);

        return [
            'event_date' => $data['event_date'] ?? null,
            'start_time' => ! empty($data['start_time']) ? $data['start_time'].':00' : null,
            'quantity' => $data['quantity'] ?? 1,
            'guest_count' => $data['guest_count'] ?? null,
            'options' => $options,
            'choices' => $choices,
            'delivery_area' => $data['delivery_area'] ?? null,
            'event_address' => $data['event_address'] ?? null,
            'notes' => isset($data['notes']) && trim($data['notes']) !== '' ? trim($data['notes']) : null,
        ];
    }
}
