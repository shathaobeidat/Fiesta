<?php

namespace App\Services\Booking;

use App\Models\BlockedDate;
use App\Models\OrderItem;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The backend is the only source of truth for availability.
 *
 * A date/slot is bookable when ALL of these hold:
 *  1. the date respects the service's advance notice (in Amman time)
 *  2. the date is not blocked for the provider or for the service
 *  3. the service has a slot on that weekday (weekly_slots)
 *  4. the slot still has capacity
 *  5. the service is under its daily_limit for that date
 *  6. the service is under its weekly_limit for that week (Saturday → Friday)
 *  7. the provider is under max_daily_bookings / max_weekly_bookings, counted over
 *     ALL of the provider's services (approved 2026-12-04). The stricter limit wins.
 *
 * Bookings that occupy capacity = paid/active bookings + unpaid bookings
 * still inside their payment hold (Order::holdingCapacity).
 */
class AvailabilityService
{
    private const WEEKDAY_KEYS = [0 => 'sun', 1 => 'mon', 2 => 'tue', 3 => 'wed', 4 => 'thu', 5 => 'fri', 6 => 'sat'];

    /** Full detail for one date: every slot with its remaining capacity. */
    public function forDate(Service $service, CarbonImmutable $date): array
    {
        $date = $date->startOfDay();
        $context = $this->context($service, $date->startOfWeek(CarbonImmutable::SATURDAY), $date->endOfWeek(CarbonImmutable::FRIDAY));

        return $this->evaluateDay($service, $date, $context);
    }

    /** Calendar view: one entry per day of the month (bookable or not, and why). */
    public function forMonth(Service $service, CarbonImmutable $month): array
    {
        $first = $month->startOfMonth()->startOfDay();
        $last = $month->endOfMonth()->startOfDay();

        // Load bookings for whole weeks around the month so weekly limits are correct.
        $context = $this->context(
            $service,
            $first->startOfWeek(CarbonImmutable::SATURDAY),
            $last->endOfWeek(CarbonImmutable::FRIDAY)
        );

        $days = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $result = $this->evaluateDay($service, $day, $context);
            $days[] = [
                'date' => $result['date'],
                'bookable' => $result['bookable'],
                'reason' => $result['reason'],
                'free_slots' => count(array_filter($result['slots'], fn ($s) => $s['available'])),
            ];
        }

        return [
            'service_id' => $service->id,
            'month' => $first->format('Y-m'),
            'days' => $days,
        ];
    }

    /** Throws nothing: used by the booking flow to re-check a chosen slot right before creating the booking. */
    public function isSlotBookable(Service $service, CarbonImmutable $date, string $startTime): bool
    {
        $result = $this->forDate($service, $date);

        return $result['bookable'] && collect($result['slots'])
            ->contains(fn ($slot) => $slot['start'] === substr($startTime, 0, 5) && $slot['available']);
    }

    // ---------------------------------------------------------------------

    private function evaluateDay(Service $service, CarbonImmutable $date, array $context): array
    {
        $rule = $service->rule;
        $dateKey = $date->toDateString();
        $weekday = self::WEEKDAY_KEYS[$date->dayOfWeek];

        $daySlots = collect($rule?->weekly_slots ?? [])->where('day', $weekday)->sortBy('start')->values();
        $dayBookings = $context['bookings']->filter(fn ($b) => $b->event_date === $dateKey);

        $weekStart = $date->startOfWeek(CarbonImmutable::SATURDAY)->toDateString();
        $weekEnd = $date->endOfWeek(CarbonImmutable::FRIDAY)->toDateString();
        $weekCount = $context['bookings']->filter(fn ($b) => $b->event_date >= $weekStart && $b->event_date <= $weekEnd)->count();

        $dailyRemaining = $rule?->daily_limit !== null ? max(0, $rule->daily_limit - $dayBookings->count()) : null;
        $weeklyRemaining = $rule?->weekly_limit !== null ? max(0, $rule->weekly_limit - $weekCount) : null;

        // Provider-wide limits: every booked service of this provider counts.
        $vendor = $service->vendor;
        $vendorDayCount = $context['vendorBookings']->filter(fn ($b) => $b->event_date === $dateKey)->count();
        $vendorWeekCount = $context['vendorBookings']->filter(fn ($b) => $b->event_date >= $weekStart && $b->event_date <= $weekEnd)->count();
        $vendorDailyRemaining = $vendor?->max_daily_bookings !== null ? max(0, $vendor->max_daily_bookings - $vendorDayCount) : null;
        $vendorWeeklyRemaining = $vendor?->max_weekly_bookings !== null ? max(0, $vendor->max_weekly_bookings - $vendorWeekCount) : null;

        $slots = $daySlots->map(function ($slot) use ($dayBookings, $dailyRemaining, $weeklyRemaining, $vendorDailyRemaining, $vendorWeeklyRemaining) {
            $booked = $dayBookings->filter(fn ($b) => substr((string) $b->start_time, 0, 5) === $slot['start'])->count();
            $remaining = max(0, (int) $slot['capacity'] - $booked);

            // The slot is limited by the day and week totals (service and provider) as well.
            foreach ([$dailyRemaining, $weeklyRemaining, $vendorDailyRemaining, $vendorWeeklyRemaining] as $limit) {
                if ($limit !== null) {
                    $remaining = min($remaining, $limit);
                }
            }

            return [
                'start' => $slot['start'],
                'end' => $slot['end'],
                'capacity' => (int) $slot['capacity'],
                'booked' => $booked,
                'remaining' => $remaining,
                'available' => $remaining > 0,
            ];
        })->all();

        $reason = match (true) {
            $date->lt($context['today']) => 'past',
            $date->lt($context['earliest']) => 'too_soon',
            in_array($dateKey, $context['blocked'], true) => 'blocked',
            $daySlots->isEmpty() => 'closed',
            $dailyRemaining === 0 => 'daily_limit_reached',
            $weeklyRemaining === 0 => 'weekly_limit_reached',
            $vendorDailyRemaining === 0 => 'vendor_daily_limit_reached',
            $vendorWeeklyRemaining === 0 => 'vendor_weekly_limit_reached',
            ! collect($slots)->contains('available', true) => 'fully_booked',
            default => null,
        };

        if ($reason !== null) {
            // Nothing can be booked that day; show the slots but mark them unavailable.
            $slots = array_map(fn ($s) => array_merge($s, ['available' => false, 'remaining' => $reason === 'fully_booked' ? $s['remaining'] : 0]), $slots);
        }

        return [
            'service_id' => $service->id,
            'date' => $dateKey,
            'bookable' => $reason === null,
            'reason' => $reason,
            'earliest_date' => $context['earliest']->toDateString(),
            'daily_remaining' => $dailyRemaining,
            'weekly_remaining' => $weeklyRemaining,
            'vendor_daily_remaining' => $vendorDailyRemaining,
            'vendor_weekly_remaining' => $vendorWeeklyRemaining,
            'slots' => $slots,
        ];
    }

    /** Everything needed to evaluate a date range, loaded with a few queries. */
    private function context(Service $service, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $service->loadMissing(['rule', 'vendor']);

        $today = CarbonImmutable::now(config('fiesta.timezone'))->startOfDay();
        $earliest = $today->addDays((int) ($service->rule?->advance_notice_days ?? 0));

        $blocked = BlockedDate::query()
            ->where(fn ($q) => $q->where('service_id', $service->id)->orWhere('vendor_id', $service->vendor_id))
            ->whereBetween('blocked_date', [$from->toDateString(), $to->toDateString()])
            ->pluck('blocked_date')
            ->map(fn ($d) => $d->toDateString())
            ->unique()
            ->values()
            ->all();

        /** @var Collection $bookings */
        $bookings = OrderItem::query()
            ->where('service_id', $service->id)
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('order', fn ($q) => $q->holdingCapacity())
            ->get(['id', 'event_date', 'start_time'])
            ->map(fn ($item) => (object) [
                'event_date' => $item->event_date->toDateString(),
                'start_time' => $item->start_time,
            ]);

        // All paid bookings of the same provider (any of their services), for the provider-wide limits.
        $vendorBookings = OrderItem::query()
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('order', fn ($q) => $q->holdingCapacity()->where('vendor_id', $service->vendor_id))
            ->get(['id', 'event_date'])
            ->map(fn ($item) => (object) ['event_date' => $item->event_date->toDateString()]);

        return compact('today', 'earliest', 'blocked', 'bookings', 'vendorBookings');
    }
}
