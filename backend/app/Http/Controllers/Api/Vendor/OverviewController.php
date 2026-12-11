<?php

namespace App\Http\Controllers\Api\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Resources\Vendor\VendorBookingResource;
use App\Models\Order;
use App\Services\Vendor\VendorBookings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/vendor/overview?range=today|7d|30d|90d|custom&date_from=&date_to= (2026-12-11)
 *
 * The same date ranges as the admin dashboard (default 30 days), in the Fiesta timezone.
 * The period covers this provider's bookings PAID in it (bookings exist only once paid):
 *
 *  metrics  pending_to_prepare (active), active_bookings (prepare), ready, delivered, cancelled,
 *           total_sales = what customers paid for the period's bookings that were not cancelled
 *  stages   the period's open bookings per stage (Pending to prepare → Active booking → Ready)
 *  trend    the period's paid bookings per hour (one day) or per day, empty buckets as 0
 *  priority bookings being prepared now, soonest event first (current work, not filtered)
 */
class OverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $today = VendorBookings::today()->toDateString();
        $data = $request->validate([
            'range' => ['nullable', 'in:today,7d,30d,90d,custom'],
            'date_from' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from', 'before_or_equal:'.$today],
        ]);
        $vendorId = $request->user()->id;
        [$start, $end] = $this->period($data);

        // This provider's bookings paid in the period (start/end are Amman days, paid_at is stored in UTC).
        $inPeriod = fn (): Builder => Order::query()
            ->where('orders.vendor_id', $vendorId)
            ->whereNotNull('orders.paid_at')
            ->whereBetween('orders.paid_at', [$start->utc(), $end->utc()]);

        $counts = $inPeriod()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (string $status) => (int) ($counts[$status] ?? 0);
        $sales = (float) $inPeriod()->where('orders.status', '!=', Order::STATUS_CANCELLED)->sum('orders.total_amount');

        $priority = VendorBookings::base($vendorId)
            ->where('orders.status', Order::STATUS_PREPARE)
            ->where('orders.payment_status', 'paid')
            ->leftJoin('order_items', fn ($j) => $j->on('order_items.order_id', '=', 'orders.id')->whereNull('order_items.deleted_at'))
            ->select('orders.*')
            ->orderByRaw('order_items.event_date IS NULL, order_items.event_date ASC')
            ->orderByRaw('order_items.start_time IS NULL, order_items.start_time ASC')
            ->orderBy('orders.id')
            ->with(VendorBookings::WITH)
            ->limit(50)
            ->get();

        return response()->json(['data' => [
            'today' => $today,
            'timezone' => config('fiesta.timezone'),
            'period' => ['range' => $data['range'] ?? '30d', 'from' => $start->toDateString(), 'to' => $end->toDateString()],
            'metrics' => [
                'pending_to_prepare' => $count(Order::STATUS_ACTIVE),
                'active_bookings' => $count(Order::STATUS_PREPARE),
                'ready' => $count(Order::STATUS_READY),
                'delivered' => $count(Order::STATUS_DELIVERED),
                'cancelled' => $count(Order::STATUS_CANCELLED),
                'total_sales' => number_format($sales, 3, '.', ''),
            ],
            'stages' => collect(Order::CANCELLABLE_STAGES)->map(fn ($s) => ['status' => $s, 'count' => $count($s)])->values(),
            'trend' => $this->trend($inPeriod()->pluck('orders.paid_at'), $start, $end),
            'priority' => VendorBookingResource::collection($priority)->resolve(),
        ]]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the period's first and last moment, in Amman time */
    private function period(array $data): array
    {
        $tz = config('fiesta.timezone');
        $now = CarbonImmutable::now($tz);

        return match ($data['range'] ?? '30d') {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            '90d' => [$now->subDays(89)->startOfDay(), $now->endOfDay()],
            'custom' => [
                CarbonImmutable::createFromFormat('Y-m-d', $data['date_from'], $tz)->startOfDay(),
                CarbonImmutable::createFromFormat('Y-m-d', $data['date_to'], $tz)->endOfDay(),
            ],
            default => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
        };
    }

    /** Paid bookings per hour (one day) or per day, with every bucket up to now filled. */
    private function trend($paidAt, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $tz = config('fiesta.timezone');
        $hourly = $start->isSameDay($end);
        $now = CarbonImmutable::now($tz);
        $last = $end->lt($now) ? $end : $now;

        $counts = collect($paidAt)
            ->map(fn ($at) => CarbonImmutable::parse($at)->setTimezone($tz))
            ->countBy(fn (CarbonImmutable $d) => $hourly ? $d->format('H:00') : $d->toDateString());

        $buckets = [];
        for ($t = $start; $t->lte($last); $t = $hourly ? $t->addHour() : $t->addDay()) {
            $key = $hourly ? $t->format('H:00') : $t->toDateString();
            $buckets[] = ['key' => $key, 'count' => (int) ($counts[$key] ?? 0)];
        }

        return [
            'unit' => $hourly ? 'hour' : 'day',
            'total' => array_sum(array_column($buckets, 'count')),
            'buckets' => $buckets,
        ];
    }
}
