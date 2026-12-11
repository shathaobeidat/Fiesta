<?php

namespace App\Services\Vendor;

use App\Models\FinancialTransaction;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queries shared by the provider dashboard. Every query starts from one provider's own
 * bookings (orders.vendor_id), so another provider's data can never be read or counted.
 *
 * A provider sees a booking once it is paid; a cancelled booking stays visible (its refund
 * may still be pending, or refunded). Unpaid bookings reserve nothing and are never shown.
 */
class VendorBookings
{
    public const VIEWS = [
        'active' => [Order::STATUS_ACTIVE, Order::STATUS_PREPARE, Order::STATUS_READY],
        'delivered' => [Order::STATUS_DELIVERED],
        'cancelled' => [Order::STATUS_CANCELLED],
    ];

    /** Relations the booking resource needs (no query per row). */
    public const WITH = ['item', 'customer:id,name,phone', 'vendorEarning', 'refunds'];

    /** The provider's visible bookings. Columns are qualified so the query can join order_items. */
    public static function base(int $vendorId): Builder
    {
        return Order::query()
            ->where('orders.vendor_id', $vendorId)
            ->where(fn (Builder $q) => $q->where('orders.payment_status', 'paid')->orWhere('orders.status', Order::STATUS_CANCELLED));
    }

    public static function inView(int $vendorId, string $view): Builder
    {
        return self::base($vendorId)->whereIn('orders.status', self::VIEWS[$view]);
    }

    /**
     * Joined with the service line for search, date filters and a stable order:
     * event date, start time, then booking id.
     */
    public static function withItem(Builder $query, string $direction = 'asc'): Builder
    {
        return $query
            ->join('order_items', fn ($j) => $j->on('order_items.order_id', '=', 'orders.id')->whereNull('order_items.deleted_at'))
            ->select('orders.*')
            ->orderBy('order_items.event_date', $direction)
            ->orderBy('order_items.start_time', $direction)
            ->orderBy('orders.id', $direction);
    }

    /** Counts per view for this provider (all of their bookings; search and date filters are not applied). */
    public static function counts(int $vendorId): array
    {
        return collect(self::VIEWS)->map(fn ($statuses, $view) => self::inView($vendorId, $view)->count())->all();
    }

    /** Sum of this provider's earning rows with one status, as a 3-decimal JOD string. Failed rows are never summed. */
    public static function earnings(int $vendorId, string $status): string
    {
        $sum = FinancialTransaction::where('vendor_id', $vendorId)
            ->where('type', FinancialTransaction::TYPE_VENDOR_EARNING)
            ->where('status', $status)
            ->sum('amount');

        return number_format((float) $sum, 3, '.', '');
    }

    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('fiesta.timezone'))->startOfDay();
    }
}
