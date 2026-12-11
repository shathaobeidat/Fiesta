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
 * Weekly times were removed (2026-12-11). Every day is open within Fiesta's working hours
 * (config fiesta.working_hours, the same for every provider), and the customer's event time is
 * the booking's start time. A date/time is bookable when ALL of these hold:
 *  1. the date respects the advance notice (in Amman time): the service's own, or the provider's
 *     "All services" notice, whichever is longer
 *  2. the date is not blocked for the provider or the service: a one-time date, or a monthly
 *     rule for that day of the month (a rule for the 31st skips shorter months)
 *  3. the time is within the working hours
 *  4. the service is under its daily_limit for that date (no limit = no cap)
 *  5. the service is under its weekly_limit for that week (Saturday → Friday)
 *  6. the provider is under max_daily_bookings / max_weekly_bookings, counted over
 *     ALL of the provider's services (approved 2026-12-04). The stricter limit wins.
 *
 * Bookings that occupy capacity = every booking going ahead (Order::holdingCapacity).
 * Bookings exist only once paid; an open payment page reserves nothing.
 *
 * Responses keep a "slots" list with one entry (the working hours window) so the calendar,
 * cart and checkout read one shape.
 */
class AvailabilityService
{
    /** Full detail for one date. */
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
        $context = $this->context($service, $first->startOfWeek(CarbonImmutable::SATURDAY), $last->endOfWeek(CarbonImmutable::FRIDAY));

        $days = [];
        for ($day = $first; $day->lte($last); $day = $day->addDay()) {
            $result = $this->evaluateDay($service, $day, $context);
            $days[] = [
                'date' => $result['date'],
                'bookable' => $result['bookable'],
                'reason' => $result['reason'],
                'free_slots' => $result['bookable'] ? 1 : 0,
            ];
        }

        return ['service_id' => $service->id, 'month' => $first->format('Y-m'), 'days' => $days];
    }

    /** Used by the booking flow to re-check a date and time right before creating the booking. */
    public function isSlotBookable(Service $service, CarbonImmutable $date, string $startTime): bool
    {
        return self::withinHours(substr($startTime, 0, 5)) && $this->forDate($service, $date)['bookable'];
    }

    /** Fiesta's working hours, e.g. ['open' => '10:00', 'close' => '23:00']. */
    public static function hours(): array
    {
        $h = config('fiesta.working_hours', []);

        return ['open' => $h['open'] ?? '10:00', 'close' => $h['close'] ?? '23:00'];
    }

    /** A start time (H:i) customers may book: from opening time until before closing time. */
    public static function withinHours(string $start): bool
    {
        $h = self::hours();

        return $start >= $h['open'] && $start < $h['close'];
    }

    /**
     * The blocked dates between two dates for a provider's service (or for the whole provider when
     * $serviceId is null), with monthly rules expanded. A rule applies from its own date onward;
     * a day that a month doesn't have (31st in April) is simply skipped.
     *
     * @return array<string> Y-m-d dates
     */
    public static function blockedBetween(int $vendorId, ?int $serviceId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = BlockedDate::query()
            ->where(fn ($q) => $q->where('vendor_id', $vendorId)->when($serviceId, fn ($q) => $q->orWhere('service_id', $serviceId)))
            ->where(fn ($q) => $q->whereBetween('blocked_date', [$from->toDateString(), $to->toDateString()])
                ->orWhere(fn ($q) => $q->where('repeat_monthly', true)->where('blocked_date', '<=', $to->toDateString())))
            ->get(['blocked_date', 'repeat_monthly']);

        $dates = [];
        foreach ($rows as $row) {
            if (! $row->repeat_monthly) {
                $dates[] = $row->blocked_date->toDateString();
                continue;
            }
            $dayOfMonth = (int) $row->blocked_date->day;
            $start = $row->blocked_date->toDateString();
            for ($m = $from->startOfMonth(); $m->lte($to); $m = $m->addMonthNoOverflow()) {
                if ($dayOfMonth > $m->daysInMonth) {
                    continue; // e.g. the 31st in a 30-day month
                }
                $date = $m->setDay($dayOfMonth)->toDateString();
                if ($date >= $start && $date >= $from->toDateString() && $date <= $to->toDateString()) {
                    $dates[] = $date;
                }
            }
        }

        return array_values(array_unique($dates));
    }

    // ---------------------------------------------------------------------

    private function evaluateDay(Service $service, CarbonImmutable $date, array $context): array
    {
        $rule = $service->rule;
        $dateKey = $date->toDateString();
        $hours = self::hours();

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

        $limits = array_filter([$dailyRemaining, $weeklyRemaining, $vendorDailyRemaining, $vendorWeeklyRemaining], fn ($v) => $v !== null);
        $remaining = $limits ? min($limits) : null; // null = no cap

        $reason = match (true) {
            $date->lt($context['today']) => 'past',
            $date->lt($context['earliest']) => 'too_soon',
            in_array($dateKey, $context['blocked'], true) => 'blocked',
            $dailyRemaining === 0 => 'daily_limit_reached',
            $weeklyRemaining === 0 => 'weekly_limit_reached',
            $vendorDailyRemaining === 0 => 'vendor_daily_limit_reached',
            $vendorWeeklyRemaining === 0 => 'vendor_weekly_limit_reached',
            default => null,
        };

        return [
            'service_id' => $service->id,
            'date' => $dateKey,
            'bookable' => $reason === null,
            'reason' => $reason,
            'earliest_date' => $context['earliest']->toDateString(),
            'hours' => $hours,
            'daily_remaining' => $dailyRemaining,
            'weekly_remaining' => $weeklyRemaining,
            'vendor_daily_remaining' => $vendorDailyRemaining,
            'vendor_weekly_remaining' => $vendorWeeklyRemaining,
            'slots' => [[
                'start' => $hours['open'],
                'end' => $hours['close'],
                'booked' => $dayBookings->count(),
                'remaining' => $reason === null ? $remaining : 0,
                'available' => $reason === null,
            ]],
        ];
    }

    /** Everything needed to evaluate a date range, loaded with a few queries. */
    private function context(Service $service, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $service->loadMissing(['rule', 'vendor']);

        $today = CarbonImmutable::now(config('fiesta.timezone'))->startOfDay();
        $earliest = $today->addDays(max((int) ($service->rule?->advance_notice_days ?? 0), (int) ($service->vendor?->advance_notice_days ?? 0)));

        $blocked = self::blockedBetween($service->vendor_id, $service->id, $from, $to);

        /** @var Collection $bookings */
        $bookings = OrderItem::query()
            ->where('service_id', $service->id)
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('order', fn ($q) => $q->holdingCapacity())
            ->get(['id', 'event_date'])
            ->map(fn ($item) => (object) ['event_date' => $item->event_date->toDateString()]);

        // All paid bookings of the same provider (any of their services), for the provider-wide limits.
        $vendorBookings = OrderItem::query()
            ->whereBetween('event_date', [$from->toDateString(), $to->toDateString()])
            ->whereHas('order', fn ($q) => $q->holdingCapacity()->where('vendor_id', $service->vendor_id))
            ->get(['id', 'event_date'])
            ->map(fn ($item) => (object) ['event_date' => $item->event_date->toDateString()]);

        return compact('today', 'earliest', 'blocked', 'bookings', 'vendorBookings');
    }
}
