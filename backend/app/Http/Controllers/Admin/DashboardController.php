<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Operational overview.
 *
 * One order = one service booking (2026-12-02); bookings paid together share a checkout_group.
 * Definitions (kept identical in the UI):
 *  - Paid sales: sum of paid booking totals, by paid_at. "Checkouts" counts distinct payments (checkout groups).
 *  - Orders needing follow-up: paid bookings that are not completed yet.
 *  - Fulfillment chart: paid bookings of the period by stage.
 */
class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'range' => ['nullable', 'in:today,7d,30d,90d,custom'],
            'date_from' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['required_if:range,custom', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from', 'before_or_equal:today'],
        ]);

        [$start, $end] = $this->resolvePeriod($request);
        $hourly = $start->isSameDay($end);

        // Previous period of the same length, for the comparison under "Paid sales".
        $lengthInSeconds = $start->diffInSeconds($end) + 1;
        $previousEnd = $start->copy()->subSecond();
        $previousStart = $previousEnd->copy()->subSeconds($lengthInSeconds - 1);

        $paidCheckouts = Order::query()
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$start, $end])
            ->get(['id', 'checkout_group', 'total_amount', 'paid_at']);

        $previousSales = Order::query()
            ->where('payment_status', 'paid')
            ->whereBetween('paid_at', [$previousStart, $previousEnd])
            ->sum('total_amount');

        return response()->json([
            'data' => [
                'period' => [
                    'from' => $start->toDateString(),
                    'to' => $end->toDateString(),
                    'granularity' => $hourly ? 'hour' : 'day',
                ],
                'cards' => [
                    'paid_sales' => [
                        'amount' => number_format((float) $paidCheckouts->sum('total_amount'), 2, '.', ''),
                        'checkouts' => $paidCheckouts->pluck('checkout_group')->unique()->count(),
                        'previous_amount' => number_format((float) $previousSales, 2, '.', ''),
                    ],
                    'orders_needing_follow_up' => Order::query()
                        ->where('payment_status', 'paid')
                        ->whereIn('status', [Order::STATUS_CONFIRMED, Order::STATUS_PREPARING, Order::STATUS_READY, Order::STATUS_IN_PROGRESS])
                        ->count(),
                    'pending_vendor_applications' => User::vendors()
                        ->where('vendor_approval_status', 'pending')
                        ->count(),
                ],
                'sales_series' => $this->salesSeries($paidCheckouts, $start, $end, $hourly),
                'fulfillment' => $this->fulfillmentCounts($start, $end),
                'recent_orders' => OrderResource::collection(
                    Order::with(['customer', 'vendor', 'item'])->latest()->limit(8)->get()
                ),
            ],
        ]);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function resolvePeriod(Request $request): array
    {
        $now = now();

        return match ($request->query('range', '30d')) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay()],
            'custom' => [
                Carbon::parse($request->query('date_from'))->startOfDay(),
                Carbon::parse($request->query('date_to'))->endOfDay(),
            ],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };
    }

    /** Paid sales per hour (single day) or per day, with empty buckets filled with zero. */
    private function salesSeries($paidCheckouts, Carbon $start, Carbon $end, bool $hourly): array
    {
        $format = $hourly ? 'Y-m-d H:00' : 'Y-m-d';

        $totals = $paidCheckouts
            ->groupBy(fn (Order $order) => $order->paid_at->format($format))
            ->map(fn ($orders) => ['amount' => (float) $orders->sum('total_amount'), 'count' => $orders->pluck('checkout_group')->unique()->count()]);

        $period = $hourly
            ? CarbonPeriod::create($start, '1 hour', $end)
            : CarbonPeriod::create($start->copy()->startOfDay(), '1 day', $end);

        $series = [];
        foreach ($period as $moment) {
            $key = $moment->format($format);
            $series[] = [
                'bucket' => $key,
                'amount' => round($totals[$key]['amount'] ?? 0, 2),
                'checkouts' => $totals[$key]['count'] ?? 0,
            ];
        }

        return $series;
    }

    /** Paid bookings by fulfillment stage, for bookings paid within the period. */
    private function fulfillmentCounts(Carbon $start, Carbon $end): array
    {
        $counts = Order::query()
            ->where('payment_status', 'paid')
            ->whereIn('status', Order::FULFILLMENT_STAGES)
            ->whereBetween('paid_at', [$start, $end])
            ->pluck('status')
            ->countBy();

        return collect(Order::FULFILLMENT_STAGES)
            ->map(fn ($stage) => ['status' => $stage, 'count' => $counts[$stage] ?? 0])
            ->values()
            ->all();
    }
}
