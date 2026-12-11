<?php

namespace App\Services\Booking;

use App\Models\CheckoutAttempt;
use App\Models\FinancialTransaction;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Automatic status changes run by the Laravel scheduler (see routes/console.php). */
class BookingLifecycle
{
    /**
     * Housekeeping: payment pages left open past their expiry are closed. They never created a
     * booking or reserved anything; the customer's bag still holds the lines.
     */
    public function expireAbandonedCheckouts(): int
    {
        return CheckoutAttempt::where('status', CheckoutAttempt::STATUS_OPEN)
            ->where('expires_at', '<=', now())
            ->update(['status' => CheckoutAttempt::STATUS_EXPIRED, 'failure_reason' => 'The payment page expired.', 'updated_at' => now()]);
    }

    /**
     * Paid bookings become Delivered automatically once the service time has ended (if the provider has not marked them)
     * (event date + the booking's end time, else the event's end time, else the end of that day; Amman time).
     * Only hourly services have their own end time since weekly times were removed. The provider's earning and Fiesta's
     * commission then become "available" for settlement.
     */
    public function deliverFinished(): int
    {
        $nowLocal = CarbonImmutable::now(config('fiesta.timezone'));
        $count = 0;

        Order::with('item')
            ->whereIn('status', Order::CANCELLABLE_STAGES)
            ->where('payment_status', 'paid')
            ->whereHas('item', fn ($q) => $q->where('event_date', '<=', $nowLocal->toDateString()))
            ->chunkById(200, function ($orders) use ($nowLocal, &$count) {
                foreach ($orders as $order) {
                    $item = $order->item;
                    $endsAt = CarbonImmutable::parse($item->event_date->toDateString().' '.($item->end_time ?? $order->event_end_time ?? '23:59:59'), config('fiesta.timezone'));

                    if ($endsAt->gt($nowLocal)) {
                        continue;
                    }

                    DB::transaction(function () use ($order) {
                        $order->forceFill(['status' => Order::STATUS_DELIVERED, 'delivered_at' => now()])->save();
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
