<?php

namespace App\Services\Booking;

use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cancelling a paid booking (approved 2026-12-04).
 *
 * Rules:
 *  - Only the booking's provider (or an admin) can cancel.
 *  - Only paid bookings that have not started yet: confirmed, preparing or ready.
 *  - The customer always gets a FULL refund of what they paid for this booking.
 *  - Fiesta's commission and the provider's earning for it are voided.
 *  - If Stripe refuses the refund, it stays "pending" and can be retried with retryRefund().
 *
 * There is no API endpoint yet: it will be called from the provider dashboard (a later phase).
 */
class CancellationService
{
    public function __construct(private readonly StripeGateway $stripe) {}

    public function cancel(Order $order, User $by, string $reason): Order
    {
        if (! $by->isAdmin() && $by->id !== $order->vendor_id) {
            throw new AuthorizationException('Only the provider of this booking can cancel it.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Please give the customer a reason for the cancellation.')]);
        }

        return DB::transaction(function () use ($order, $by, $reason): Order {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->payment_status !== 'paid' || ! in_array($order->status, Order::CANCELLABLE_STAGES, true)) {
                throw ValidationException::withMessages([
                    'booking' => __('Only paid bookings that have not started yet can be cancelled.'),
                ]);
            }

            $payment = $order->transactions()
                ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
                ->where('status', 'paid')
                ->latest('id')
                ->firstOrFail();

            $order->forceFill([
                'status' => Order::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancellation_reason' => $reason,
            ])->save();

            // The booking will not happen: nobody earns anything from it.
            $order->transactions()
                ->whereIn('type', [FinancialTransaction::TYPE_PLATFORM_COMMISSION, FinancialTransaction::TYPE_VENDOR_EARNING])
                ->whereIn('status', ['pending', 'available'])
                ->update(['status' => 'failed', 'failure_reason' => 'Booking cancelled.', 'updated_at' => now()]);

            $refund = FinancialTransaction::create([
                'order_id' => $order->id,
                'type' => FinancialTransaction::TYPE_REFUND,
                'amount' => $payment->amount, // full refund
                'currency' => $payment->currency,
                'status' => 'pending',
                'payment_method' => 'stripe',
                'failure_reason' => 'Booking cancelled by the provider: '.$reason,
            ]);

            $this->sendRefund($order, $refund, (string) $payment->stripe_payment_intent_id);

            return $order->refresh();
        });
    }

    /** Tries again a cancellation refund that Stripe refused earlier. */
    public function retryRefund(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            $refund = $order->transactions()
                ->where('type', FinancialTransaction::TYPE_REFUND)
                ->where('status', 'pending')
                ->latest('id')
                ->first();

            if ($order->status !== Order::STATUS_CANCELLED || ! $refund) {
                throw ValidationException::withMessages(['booking' => __('This booking has no pending refund.')]);
            }

            $paymentIntent = (string) $order->transactions()
                ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
                ->where('status', 'paid')
                ->latest('id')
                ->value('stripe_payment_intent_id');

            $this->sendRefund($order, $refund, $paymentIntent);

            return $order->refresh();
        });
    }

    /** Asks Stripe for the refund; on success the refund is "paid" and the booking "refunded". */
    private function sendRefund(Order $order, FinancialTransaction $refund, string $paymentIntent): void
    {
        try {
            // Same key for retries of the same refund row, so Stripe never pays it twice.
            $refundId = $this->stripe->refund($paymentIntent, Money::toFils($refund->amount), 'fiesta-cancel-refund-'.$refund->id);
        } catch (Throwable $e) {
            report($e);

            return; // stays "pending"; payment_status stays "paid" until the money is really returned
        }

        $refund->forceFill(['status' => 'paid', 'transaction_reference' => $refundId, 'paid_at' => now()])->save();
        $order->forceFill(['payment_status' => 'refunded'])->save();
    }
}
