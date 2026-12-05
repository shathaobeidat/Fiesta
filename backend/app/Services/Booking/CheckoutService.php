<?php

namespace App\Services\Booking;

use App\Models\CartItem;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use App\Notifications\NewBookingForProvider;
use App\Services\Payments\StripeGateway;
use App\Support\Money;
use App\Support\StripeAmount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Turns the customer's bag into independent bookings and takes payment with Stripe.
 *
 * Approved rule (2026-12-02): NOTHING is reserved before a successful payment.
 * The bag and an open Stripe page do not take the slot, and the provider never sees unpaid bookings.
 *
 * Flow:
 *  1. start(): every bag line → one Order (pending_payment, invisible to the provider) + one
 *     OrderItem (price snapshots), all sharing a checkout_group; one Stripe page for all of them.
 *  2. recordPaid() (webhook, or when the customer returns): for each booking the slot is
 *     checked again under a lock. Still free → confirmed (commission + provider earning recorded).
 *     Taken meanwhile by another paid booking → that booking's amount is refunded automatically.
 *  3. payAgain(): the customer may open a new Stripe page as often as needed; older pages are
 *     closed first so the same booking can never be paid twice.
 */
class CheckoutService
{
    public function __construct(
        private readonly CartService $cart,
        private readonly PackageCartService $packages,
        private readonly PricingService $pricing,
        private readonly AvailabilityService $availability,
        private readonly StripeGateway $stripe,
    ) {}

    // ---------------------------------------------------------------------
    // 1. Start checkout
    // ---------------------------------------------------------------------

    /** @return array{checkout_group:string, url:string, bookings:Collection} */
    /**
     * @param  array|null  $event  the Checkout event details for service lines:
     *                             {event_date, event_time, delivery_area, event_address} (approved 2026-12-04).
     *                             Each service gets its provider's latest free slot at or before event_time.
     *                             Package lines keep the date chosen in the Planner / on the package page.
     */
    public function start(User $customer, ?array $cartItemIds = null, ?array $event = null, ?array $location = null): array
    {
        // Saved on every booking of this checkout: the event end time (service lines only) and the pinned location.
        $details = ['location_lat' => $location['lat'] ?? null, 'location_lng' => $location['lng'] ?? null];

        if (! $this->stripe->isConfigured()) {
            throw ValidationException::withMessages(['payment' => __('Online payment is not configured yet. Please try again later.')]);
        }

        $items = $customer->cartItems()
            ->when($cartItemIds, fn ($q) => $q->whereIn('id', $cartItemIds))
            ->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => __('Your bag is empty.')]);
        }

        $group = (string) Str::uuid();
        $expiresAt = $this->pageExpiry();

        // Every line is re-validated (price rules, options, area, and that the slot is free right now).
        // A package line becomes one booking per service, all in the same checkout group.
        $placesUsed = []; // provider id => places this checkout already takes that day (provider limits)
        $orders = DB::transaction(fn () => $items->flatMap(fn (CartItem $item) => $item->item_type === 'package'
            ? $this->createPackageBookings($customer, $item, $group, $expiresAt, $details)
            : [$this->createBooking($customer, $item, $group, $expiresAt, $event, $placesUsed, $details + ['event_end_time' => isset($event['event_end_time']) ? $event['event_end_time'].':00' : null])])->values());

        try {
            $session = $this->openStripePage($customer, $group, $orders, $expiresAt);
        } catch (Throwable $e) {
            $this->closeAfterStripeError($orders, $e);
        }

        // The lines are now waiting for payment; they leave the bag.
        CartItem::whereIn('id', $items->pluck('id'))->delete();

        return ['checkout_group' => $group, 'url' => $session->url, 'bookings' => $orders];
    }

    private function createBooking(User $customer, CartItem $item, string $group, CarbonImmutable $expiresAt, ?array $event, array &$placesUsed, array $details = []): Order
    {
        [$service, $quote, $slot, $eventDate, $address] = $this->planServiceLine($item, $event, $placesUsed);

        return $this->storeBooking($customer, $item, $group, $expiresAt, $service, $quote, $slot, $eventDate, $item->guest_count, null, $address, $details);
    }

    /**
     * Price and time of one service line at Checkout.
     * With event details: the event's area/address, and the latest free slot at or before the event time.
     * Without (older lines that already have a date): the line's own date and slot.
     *
     * @return array{0: Service, 1: array, 2: array, 3: string, 4: ?string} [service, quote, slot, date, address]
     */
    public function planServiceLine(CartItem $item, ?array $event, array &$placesUsed): array
    {
        $choices = $this->cart->choices($item);

        if ($event === null) {
            if (empty($choices['event_date'])) {
                throw ValidationException::withMessages(['event' => __('Please choose the date and time of your event.')]);
            }
            [$service, $quote, $slot] = $this->cart->validateLine($item->service_id, $choices);

            return [$service, $quote, $slot, $choices['event_date'], $item->event_address];
        }

        [$service, $quote] = $this->cart->validateLine($item->service_id, array_merge($choices, [
            'event_date' => null,
            'start_time' => null,
            'delivery_area' => $event['delivery_area'],
        ]));

        $date = CarbonImmutable::createFromFormat('Y-m-d', $event['event_date'], config('fiesta.timezone'))->startOfDay();
        $slot = $this->packages->pickSlot($service, $date, $event['event_time'], $placesUsed[$service->vendor_id] ?? 0);
        $placesUsed[$service->vendor_id] = ($placesUsed[$service->vendor_id] ?? 0) + 1;

        return [$service, $quote, $slot, $event['event_date'], $event['event_address'] ?? null];
    }

    /**
     * Checkout page preview: every bag line with its time, price and delivery for this event,
     * or the reason it cannot be booked. Nothing is saved.
     */
    public function preview(User $customer, array $event, ?array $cartItemIds = null): array
    {
        $items = $customer->cartItems()->when($cartItemIds, fn ($q) => $q->whereIn('id', $cartItemIds))->orderBy('id')->get();
        $placesUsed = [];
        $lines = [];
        $totalFils = 0;
        $chargeMinor = 0; // what the card is charged, in Stripe's currency (each line converted like the Stripe line items)

        foreach ($items as $item) {
            if ($item->item_type === 'package') {
                $status = $this->packages->describe($item, $customer);
                $total = $status['quote']['totals']['total'] ?? null;
                $lines[] = [
                    'id' => $item->id, 'type' => 'package', 'available' => $status['available'], 'problem' => $status['problem'],
                    'event_date' => $item->event_date?->toDateString(), 'event_time' => substr((string) $item->start_time, 0, 5),
                    'total' => $total,
                ];
            } else {
                try {
                    [$service, $quote, $slot] = $this->planServiceLine($item, $event, $placesUsed);
                    $total = $quote['total'];
                    $lines[] = [
                        'id' => $item->id, 'type' => 'service', 'available' => true, 'problem' => null,
                        'service_id' => $service->id, 'start_time' => $slot['start'], 'end_time' => $slot['end'],
                        'subtotal' => $quote['subtotal'], 'delivery_fee' => $quote['delivery_fee'], 'total' => $total,
                    ];
                } catch (ValidationException $e) {
                    $total = null;
                    $lines[] = ['id' => $item->id, 'type' => 'service', 'available' => false, 'problem' => collect($e->errors())->flatten()->first(), 'total' => null];
                }
            }
            $totalFils += $total !== null ? Money::toFils($total) : 0;
            $chargeMinor += $total !== null ? StripeAmount::fromFils(Money::toFils($total)) : 0;
        }

        return [
            'lines' => $lines,
            'total' => Money::format($totalFils),
            'payable' => $lines !== [] && collect($lines)->every('available'),
            'currency' => config('fiesta.currency'),
            // Shown to the customer before paying when Stripe charges another currency (e.g. "USD 138.18").
            'charge' => StripeAmount::isDinar() ? null : [
                'currency' => strtoupper(StripeAmount::currency()),
                'amount' => number_format($chargeMinor / 100, 2, '.', ''),
                'rate' => (float) config('fiesta.stripe_rate'),
            ],
        ];
    }

    /** One booking per service of the package; the whole package is re-priced and re-scheduled first. */
    private function createPackageBookings(User $customer, CartItem $item, string $group, CarbonImmutable $expiresAt, array $details = []): array
    {
        $package = $this->packages->findPackage((int) $item->package_id, $customer);
        if (! $package) {
            throw ValidationException::withMessages(['package' => __('A package in your bag is no longer available.')]);
        }

        $choices = $this->packages->choices($item);
        $quote = $this->packages->quote($package, $choices);

        return array_map(fn (array $line) => $this->storeBooking(
            $customer, $item, $group, $expiresAt, $line['service'], $line['quote'], $line['slot'],
            $choices['event_date'], $package->guest_count, $package->id, null, $details,
        ), $quote['lines']);
    }

    private function storeBooking(
        User $customer, CartItem $item, string $group, CarbonImmutable $expiresAt,
        Service $service, array $quote, array $slot, string $eventDate, ?int $guestCount, ?int $packageId, ?string $address = null,
        array $details = [],
    ): Order {
        $subtotal = Money::toFils($quote['subtotal']);
        $discount = Money::toFils($quote['discount_amount']);
        $providerDiscount = Money::toFils($quote['provider_discount_amount'] ?? '0');
        $delivery = Money::toFils($quote['delivery_fee']);
        $total = Money::toFils($quote['total']);

        // Commission on the genuine price minus Fiesta's share of any package discount. Delivery is excluded.
        $rate = (float) config('fiesta.commission_rate');
        $commission = $this->pricing->commissionFils($subtotal, $discount, $providerDiscount, $rate);

        $order = new Order([
            'customer_id' => $customer->id,
            'event_address' => $address ?? $item->event_address,
            'delivery_area' => $quote['delivery_area'],
            'notes' => $item->notes,
        ]);
        $order->forceFill([
            'order_reference' => 'FST-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),
            'checkout_group' => $group,
            'vendor_id' => $service->vendor_id,
            'delivery_fee' => Money::format($delivery),
            'subtotal' => Money::format($subtotal),
            'discount_amount' => Money::format($discount),
            'provider_discount_amount' => Money::format($providerDiscount),
            'total_amount' => Money::format($total),
            'commission_rate' => $rate,
            'commission_amount' => Money::format($commission),
            'status' => Order::STATUS_PENDING_PAYMENT,
            'payment_status' => 'pending',
            'expires_at' => $expiresAt, // only "pay before" for this page; reserves nothing
            'event_end_time' => $details['event_end_time'] ?? null,
            'location_lat' => $details['location_lat'] ?? null,
            'location_lng' => $details['location_lng'] ?? null,
        ])->save();

        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'package_id' => $packageId,
            'service_name_snapshot' => $service->name,
            'pricing_method_snapshot' => $service->pricing_method,
            'quantity' => $quote['units'],
            'guest_count' => $guestCount,
            'event_date' => $eventDate,
            'start_time' => $slot['start'].':00',
            'end_time' => $slot['end'].':00',
            'unit_price_snapshot' => $quote['unit_price'],
            'total_price_snapshot' => $quote['base_amount'],
            // Add-ons and the customer's choices (size, flavour...), as agreed at booking time.
            'options_snapshot' => array_merge($quote['options'], array_map(fn ($c) => [
                'key' => $c['group'].':'.$c['key'],
                'name' => $c['group_name'].': '.$c['name'],
                'name_ar' => ($c['group_name_ar'] ?? $c['group_name']).': '.($c['name_ar'] ?? $c['name']),
                'price' => $c['price'],
            ], $quote['choices'] ?? [])),
        ]);

        return $order->load('item.service');
    }

    // ---------------------------------------------------------------------
    // 3. Pay again (customer closed or cancelled the Stripe page) — no limit
    // ---------------------------------------------------------------------

    public function payAgain(User $customer, string $group): string
    {
        // A previous page may have been paid just now (webhook not received yet).
        $this->reconcile($customer, $group);

        // Unpaid bookings can be paid again at any time (even after an earlier page expired),
        // as long as the slot is still free. Paid or refunded ones are never charged again.
        $orders = $this->groupOrders($customer, $group)
            ->filter(fn (Order $o) => $o->isAwaitingPayment())
            ->values();

        if ($orders->isEmpty()) {
            throw ValidationException::withMessages(['payment' => __('There is nothing left to pay for this checkout.')]);
        }

        // Tell the customer now if a slot was taken meanwhile, instead of charging and refunding.
        foreach ($orders as $order) {
            if (! $this->slotStillFree($order)) {
                throw ValidationException::withMessages(['payment' => __('The time for :service has just been booked by someone else. Please choose another time.', ['service' => $order->item->service_name_snapshot])]);
            }
        }

        // Close older Stripe pages so the same bookings can never be paid twice.
        $this->closeOpenPages($orders);

        $expiresAt = $this->pageExpiry();
        $orders->each(fn (Order $o) => $o->forceFill(['status' => Order::STATUS_PENDING_PAYMENT, 'expires_at' => $expiresAt])->save());

        return $this->openStripePage($customer, $group, $orders, $expiresAt)->url;
    }

    // ---------------------------------------------------------------------
    // 2. Payment results
    // ---------------------------------------------------------------------

    /** Called by the webhook and by reconcile(). Safe to call many times for the same session. */
    public function recordPaid(Session $session): bool
    {
        if ($session->livemode !== false || $session->payment_status !== 'paid' || strtolower((string) $session->currency) !== StripeAmount::currency()) {
            return false;
        }

        return DB::transaction(function () use ($session): bool {
            $attempts = FinancialTransaction::where('stripe_session_id', $session->id)
                ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
                ->lockForUpdate()
                ->get();

            if ($attempts->isEmpty()) {
                return false;
            }

            // The amount Stripe collected must equal what we asked for (each booking converted on its own, like the line items).
            if ($attempts->sum(fn ($a) => StripeAmount::fromFils(Money::toFils($a->amount))) !== (int) $session->amount_total) {
                Log::warning('Stripe amount mismatch', ['session' => $session->id, 'amount_total' => $session->amount_total]);

                return false;
            }

            $paymentIntent = is_string($session->payment_intent) ? $session->payment_intent : null;

            foreach ($attempts as $attempt) {
                if ($attempt->status === 'paid') {
                    continue; // already recorded (the webhook and the return page can both arrive)
                }

                $attempt->forceFill(['status' => 'paid', 'paid_at' => now(), 'stripe_payment_intent_id' => $paymentIntent, 'failure_reason' => null])->save();

                $order = Order::with('item.service')->lockForUpdate()->find($attempt->order_id);

                // Lock the provider, then the service, so two payments for the last place
                // (of the service, or of the provider's daily/weekly limit) are decided one after the other.
                // Always provider first, then service: the same order everywhere avoids deadlocks.
                User::whereKey($order->vendor_id)->lockForUpdate()->first();
                Service::whereKey($order->item->service_id)->lockForUpdate()->first();

                if ($order->payment_status === 'paid') {
                    $this->refund($order, $attempt, 'This booking was already paid.');
                } elseif (! $this->slotStillFree($order)) {
                    $this->refund($order, $attempt, 'The time was booked by another customer before this payment completed.');
                } else {
                    $this->confirm($order);
                }
            }

            return true;
        });
    }

    /** A Stripe page expired or its payment failed: that attempt is closed. */
    public function recordFailed(Session $session, string $reason): void
    {
        FinancialTransaction::where('stripe_session_id', $session->id)
            ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
            ->where('status', 'pending')
            ->update(['status' => 'failed', 'failure_reason' => $reason, 'updated_at' => now()]);
    }

    /** When the customer comes back from Stripe, ask Stripe directly (works even before the webhook arrives). */
    public function reconcile(User $customer, string $group, ?string $sessionId = null): void
    {
        $orderIds = $this->groupOrders($customer, $group)->pluck('id');

        $sessionIds = FinancialTransaction::whereIn('order_id', $orderIds)
            ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
            ->where('status', 'pending')
            ->when($sessionId, fn ($q) => $q->where('stripe_session_id', $sessionId))
            ->distinct()
            ->pluck('stripe_session_id');

        foreach ($sessionIds as $id) {
            try {
                $this->recordPaid($this->stripe->retrieveCheckoutSession($id));
            } catch (ApiErrorException $e) {
                report($e);
            }
        }
    }

    // ---------------------------------------------------------------------

    private function confirm(Order $order): void
    {
        $now = now();

        $order->forceFill([
            'payment_status' => 'paid',
            'paid_at' => $now,
            'status' => Order::STATUS_CONFIRMED,
            'confirmed_at' => $now,
            'expires_at' => null,
        ])->save();

        $commission = Money::toFils($order->commission_amount);
        $earning = Money::toFils($order->total_amount) - $commission; // includes the full delivery fee

        // "pending" until the service is completed, then "available" for settlement.
        FinancialTransaction::create([
            'order_id' => $order->id, 'vendor_id' => $order->vendor_id,
            'type' => FinancialTransaction::TYPE_PLATFORM_COMMISSION,
            'amount' => Money::format($commission), 'currency' => config('fiesta.currency'), 'status' => 'pending',
        ]);
        FinancialTransaction::create([
            'order_id' => $order->id, 'vendor_id' => $order->vendor_id,
            'type' => FinancialTransaction::TYPE_VENDOR_EARNING,
            'amount' => Money::format($earning), 'currency' => config('fiesta.currency'), 'status' => 'pending',
        ]);

        // Any other open page for this booking is no longer needed.
        $order->paymentAttempts()->where('status', 'pending')
            ->update(['status' => 'failed', 'failure_reason' => 'Another payment for this booking succeeded.', 'updated_at' => $now]);

        // Tell the provider once the payment is saved: what, when and where (with the pinned location).
        // A mail problem must never undo a payment, so it is only reported.
        DB::afterCommit(function () use ($order) {
            try {
                $order->vendor?->notify(new NewBookingForProvider($order));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Gives this booking's amount back to the customer through Stripe.
     * If Stripe refuses, the refund is recorded as "pending" so Fiesta can return it manually.
     */
    private function refund(Order $order, FinancialTransaction $attempt, string $reason): void
    {
        $fils = Money::toFils($attempt->amount);
        $refundId = null;
        $error = null;

        try {
            $refundId = $this->stripe->refund((string) $attempt->stripe_payment_intent_id, $fils, 'fiesta-refund-'.$attempt->id);
        } catch (Throwable $e) {
            report($e);
            $error = 'Automatic refund failed; Fiesta must refund this amount manually.';
        }

        FinancialTransaction::create([
            'order_id' => $order->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'amount' => Money::format($fils),
            'currency' => config('fiesta.currency'),
            'status' => $refundId ? 'paid' : 'pending',
            'payment_method' => 'stripe',
            'transaction_reference' => $refundId,
            'paid_at' => $refundId ? now() : null,
            'failure_reason' => trim($reason.' '.($error ?? '')),
        ]);

        // A second payment for an already confirmed booking leaves the booking as it is.
        if ($order->payment_status !== 'paid') {
            $order->forceFill([
                'status' => Order::STATUS_EXPIRED,
                'payment_status' => $refundId ? 'refunded' : 'paid',
                'paid_at' => now(),
                'expires_at' => null,
            ])->save();
        }
    }

    private function openStripePage(User $customer, string $group, Collection $orders, CarbonImmutable $expiresAt): Session
    {
        $lineItems = $orders->map(function (Order $order) {
            $fils = Money::toFils($order->total_amount);
            if (StripeAmount::isDinar() && $fils % 10 !== 0) {
                // Stripe charges JOD in multiples of 10 fils (0.010 JOD).
                throw ValidationException::withMessages(['payment' => __('This amount cannot be charged online. Please contact Fiesta support.')]);
            }

            $item = $order->item;

            return [
                'quantity' => 1,
                'price_data' => [
                    'currency' => StripeAmount::currency(),
                    'unit_amount' => StripeAmount::fromFils($fils),
                    'product_data' => [
                        'name' => $item->service_name_snapshot,
                        'description' => sprintf('%s · %s %s · %s', $order->order_reference, $item->event_date->toDateString(), substr($item->start_time, 0, 5), $order->delivery_area),
                    ],
                ],
            ];
        })->values()->all();

        $frontend = config('fiesta.frontend_url');
        $pageNumber = FinancialTransaction::whereIn('order_id', $orders->pluck('id'))->distinct()->count('stripe_session_id') + 1;

        $session = $this->stripe->createCheckoutSession([
            'mode' => 'payment',
            'line_items' => $lineItems,
            'customer_email' => $customer->email,
            'client_reference_id' => $group,
            'metadata' => ['fiesta_checkout_group' => $group, 'fiesta_customer_id' => (string) $customer->id],
            'payment_intent_data' => ['metadata' => ['fiesta_checkout_group' => $group]],
            'expires_at' => $expiresAt->getTimestamp(),
            'success_url' => $frontend.'/purchases?checkout='.$group.'&session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => $frontend.'/purchases?checkout='.$group.'&cancelled=1',
        ], 'fiesta-'.$group.'-'.$pageNumber);

        foreach ($orders as $order) {
            FinancialTransaction::create([
                'order_id' => $order->id,
                'type' => FinancialTransaction::TYPE_CUSTOMER_PAYMENT,
                'amount' => $order->total_amount,
                'currency' => config('fiesta.currency'),
                'status' => 'pending',
                'payment_method' => 'stripe',
                'stripe_session_id' => $session->id,
            ]);
        }

        return $session;
    }

    /** Closes older Stripe pages for these bookings; a page that was paid in the meantime is recorded instead. */
    private function closeOpenPages(Collection $orders): void
    {
        $sessionIds = FinancialTransaction::whereIn('order_id', $orders->pluck('id'))
            ->where('type', FinancialTransaction::TYPE_CUSTOMER_PAYMENT)
            ->where('status', 'pending')
            ->distinct()
            ->pluck('stripe_session_id');

        foreach ($sessionIds as $id) {
            try {
                $this->recordFailed($this->stripe->expireCheckoutSession($id), 'Replaced by a new payment page.');
            } catch (ApiErrorException) {
                // The page could not be closed (for example it was just paid): check it instead.
                $session = $this->stripe->retrieveCheckoutSession($id);
                if ($this->recordPaid($session)) {
                    throw ValidationException::withMessages(['payment' => __('This checkout has just been paid.')]);
                }
                $this->recordFailed($session, 'Replaced by a new payment page.');
            }
        }
    }

    private function closeAfterStripeError(Collection $orders, Throwable $e): never
    {
        Order::whereIn('id', $orders->pluck('id'))->update(['status' => Order::STATUS_EXPIRED, 'expires_at' => now()]);

        if ($e instanceof ValidationException) {
            throw $e;
        }

        report($e);
        throw ValidationException::withMessages(['payment' => __('We could not open the payment page. Your bag is unchanged; please try again.')]);
    }

    /** Free = not taken by PAID bookings (unpaid ones never count). */
    private function slotStillFree(Order $order): bool
    {
        $item = $order->item;

        return $this->availability->isSlotBookable(
            $item->service,
            CarbonImmutable::parse($item->event_date->toDateString(), config('fiesta.timezone')),
            (string) $item->start_time
        );
    }

    private function groupOrders(User $customer, string $group): Collection
    {
        $orders = Order::with('item.service')
            ->where('customer_id', $customer->id)
            ->where('checkout_group', $group)
            ->get();

        abort_if($orders->isEmpty(), 404);

        return $orders;
    }

    /** Stripe requires a Checkout page to stay open at least 30 minutes. */
    private function pageExpiry(): CarbonImmutable
    {
        return CarbonImmutable::now()->addMinutes(max(30, (int) config('fiesta.payment_page_minutes')))->addMinute();
    }
}
