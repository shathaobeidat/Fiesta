<?php

namespace App\Services\Booking;

use App\Models\FinancialTransaction;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Automatic status changes run by the Laravel scheduler (see routes/console.php). */
class BookingLifecycle
{
    /**
     * Housekeeping: unpaid bookings whose Stripe page has closed are marked "expired".
     * (They never reserved a slot; the customer can still pay later from My Purchases.)
     */
    public function expireUnpaid(): int
    {
        $ids = Order::where('status', Order::STATUS_PENDING_PAYMENT)
            ->where('payment_status', '!=', 'paid')
            ->where('expires_at', '<=', now())
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        DB::transaction(function () use ($ids) {
            Order::whereIn('id', $ids)->update(['status' => Order::STATUS_EXPIRED, 'updated_at' => now()]);
            FinancialTransaction::whereIn('order_id', $ids)
                ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
                ->where('status', 'pending')
                ->update(['status' => 'failed', 'failure_reason' => 'The payment page expired.', 'updated_at' => now()]);
        });

        return $ids->count();
    }

    /**
     * Paid bookings become Completed automatically once the service time has ended
     * (event date + end time, Amman time). The provider's earning and Fiesta's
     * commission then become "available" for settlement.
     */
    public function completeFinished(): int
    {
        $nowLocal = CarbonImmutable::now(config('fiesta.timezone'));
        $count = 0;

        Order::with('item')
            ->whereIn('status', ['confirmed', 'preparing', 'ready', 'in_progress'])
            ->where('payment_status', 'paid')
            ->whereHas('item', fn ($q) => $q->where('event_date', '<=', $nowLocal->toDateString()))
            ->chunkById(200, function ($orders) use ($nowLocal, &$count) {
                foreach ($orders as $order) {
                    $item = $order->item;
                    $endsAt = CarbonImmutable::parse($item->event_date->toDateString().' '.($item->end_time ?? '23:59:59'), config('fiesta.timezone'));

                    if ($endsAt->gt($nowLocal)) {
                        continue;
                    }

                    DB::transaction(function () use ($order) {
                        $order->forceFill(['status' => Order::STATUS_COMPLETED, 'completed_at' => now()])->save();
                        $order->transactions()
                            ->whereIn('type', [FinancialTransaction::TYPE_PLATFORM_COMMISSION, FinancialTransaction::TYPE_VENDOR_EARNING])
                            ->where('status', 'pending')
                            ->update(['status' => 'available', 'updated_at' => now()]);
                    });
                    $count++;
                }
            });

        return $count;
    }
}
