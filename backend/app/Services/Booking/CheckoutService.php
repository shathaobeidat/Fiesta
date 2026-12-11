<?php

namespace App\Services\Booking;

use App\Models\CartItem;
use App\Models\CheckoutAttempt;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\Localized;
use Stripe\Checkout\Session;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Takes payment for the customer's bag with Stripe and turns it into independent bookings.
 *
 * Lifecycle (approved 2026-12-11): a booking exists only once it is paid.
 *  1. start(): every bag line is re-validated and planned (price, time, snapshots). One
 *     CheckoutAttempt keeps the plan and one Stripe page charges for it. Nothing is reserved,
 *     no booking is created and the bag is not touched: unpaid lines stay in the bag.
 *  2. recordPaid() (webhook, or when the customer returns): for each planned booking the time is
 *     checked again under a lock. Still free → an active booking (commission and provider
 *     earning recorded). Taken meanwhile → a cancelled booking with its amount refunded
 *     automatically. The paid lines then leave the bag.
 *  3. A new checkout closes the customer's older open pages first, so the same bag line can
 *     never be paid twice.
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

    /**
     * @param  array|null  $event  the Checkout event details for service lines:
     *                             {event_date, event_time, delivery_area, event_address} (approved 2026-12-04).
     *                             Each service gets its provider's latest free slot at or before event_time.
     *                             Package lines added in one click take this event too; older package
     *                             lines with their own date keep it.
     * @return array{checkout_group:string, url:string, bookings:array}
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

        // An older page may have been paid just now; otherwise it is closed so these lines are paid only once.
        $this->closeOpenPages($customer);
        $items = $items->filter(fn (CartItem $item) => CartItem::whereKey($item->id)->exists())->values();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['payment' => __('This checkout has just been paid.')]);
        }

        $group = (string) Str::uuid();
        $expiresAt = $this->pageExpiry();

        // Every line is re-validated (price rules, options, area, and that the slot is free right now).
        // A package line becomes one booking per service, all in the same checkout group.
        $placesUsed = []; // provider id => places this checkout already takes that day (provider limits)
        $eventDetails = $details + ['event_end_time' => isset($event['event_end_time']) ? $event['event_end_time'].':00' : null];
        // A closure (not an arrow function) so every line adds to the same $placesUsed.
        $planned = $items->flatMap(function (CartItem $item) use ($customer, $details, $eventDetails, $event, &$placesUsed) {
            if ($item->item_type !== 'package') {
                return [$this->planBooking($item, $event, $placesUsed, $eventDetails)];
            }

            return $item->event_date
                ? $this->planPackageBookings($customer, $item, $details) // its own date: counted on that date only
                : $this->planPackageBookings($customer, $item, $eventDetails, $event, $placesUsed);
        })->values()->all();

        $attempt = CheckoutAttempt::create([
            'checkout_group' => $group,
            'customer_id' => $customer->id,
            'status' => CheckoutAttempt::STATUS_OPEN,
            'amount' => Money::format(array_sum(array_map(fn ($b) => Money::toFils($b['total']), $planned))),
            'currency' => config('fiesta.currency'),
            'cart_item_ids' => $items->pluck('id')->all(),
            'bookings' => $planned,
            'expires_at' => $expiresAt,
        ]);

        try {
            $session = $this->openStripePage($customer, $attempt, $expiresAt);
        } catch (Throwable $e) {
            $attempt->forceFill(['status' => CheckoutAttempt::STATUS_FAILED, 'failure_reason' => 'The payment page could not be opened.'])->save();
            if ($e instanceof ValidationException) {
                throw $e;
            }
            report($e);
            throw ValidationException::withMessages(['payment' => __('We could not open the payment page. Your bag is unchanged; please try again.')]);
        }

        // The bag is unchanged: its lines leave only when this payment succeeds.
        return ['checkout_group' => $group, 'url' => $session->url, 'bookings' => $planned];
    }

    private function planBooking(CartItem $item, ?array $event, array &$placesUsed, array $details = []): array
    {
        [$service, $quote, $slot, $eventDate, $address] = $this->planServiceLine($item, $event, $placesUsed);

        return $this->bookingPlan($item, $service, $quote, $slot, $eventDate, $item->guest_count, null, $address, $details);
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
                // A package added in one click takes the Checkout event (and shares the providers' places with the bag).
                $own = []; // a package with its own date counts its places on that date only
                $status = $item->event_date ? $this->packages->describe($item, $customer, null, $own) : $this->packages->describe($item, $customer, $event, $placesUsed);
                $total = $status['quote']['totals']['total'] ?? null;
                $choices = $this->packages->choices($item, $event);
                $lines[] = [
                    'id' => $item->id, 'type' => 'package', 'available' => $status['available'], 'problem' => $status['problem'],
                    'event_date' => $choices['event_date'] ?? null, 'event_time' => $choices['event_time'] ?? null,
                    'own_date' => (bool) $item->event_date,
                    'delivery_fee' => $status['quote']['totals']['delivery_fees'] ?? null,
                    'total' => $total,
                ];
            } else {
                try {
                    [$service, $quote, $slot] = $this->planServiceLine($item, $event, $placesUsed);
                    $total = $quote['total'];
                    $lines[] = [
                        'id' => $item->id, 'type' => 'service', 'available' => true, 'problem' => null,
                        'service_id' => $service->id, 'start_time' => $slot['start'], 'end_time' => $this->bookedEnd($service, $slot, (int) $quote['units']),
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
    private function planPackageBookings(User $customer, CartItem $item, array $details = [], ?array $event = null, array &$placesUsed = []): array
    {
        $package = $this->packages->findPackage((int) $item->package_id, $customer);
        if (! $package) {
            throw ValidationException::withMessages(['package' => __('A package in your bag is no longer available.')]);
        }

        $choices = $this->packages->choices($item, $event);
        if ($choices === null) {
            throw ValidationException::withMessages(['event' => __('Please choose the date and time of your event.')]);
        }
        $quote = $this->packages->quote($package, $choices, $placesUsed);

        return array_map(fn (array $line) => $this->bookingPlan(
            $item, $line['service'], $line['quote'], $line['slot'],
            $choices['event_date'], $package->guest_count, $package->id, null, $details,
        ), $quote['lines']);
    }

    /**
     * Everything one booking will need once paid: prices, commission, time and snapshots of the
     * service as it is now (later edits by the provider never change it). Nothing is saved here.
     */
    private function bookingPlan(
        CartItem $item, Service $service, array $quote, array $slot, string $eventDate, ?int $guestCount, ?int $packageId, ?string $address = null,
        array $details = [],
    ): array {
        $subtotal = Money::toFils($quote['subtotal']);
        $discount = Money::toFils($quote['discount_amount']);
        $providerDiscount = Money::toFils($quote['provider_discount_amount'] ?? '0');

        // Commission on the genuine price minus Fiesta's share of any package discount. Delivery is excluded.
        $rate = (float) config('fiesta.commission_rate');

        return [
            'cart_item_id' => $item->id,
            'reference' => 'FST-'.now()->format('ymd').'-'.Str::upper(Str::random(6)),
            'vendor_id' => $service->vendor_id,
            'service_id' => $service->id,
            'package_id' => $packageId,
            'service_name' => $service->name,
            'pricing_method' => $service->pricing_method,
            'units' => $quote['units'],
            'guest_count' => $guestCount,
            'event_date' => $eventDate,
            'start_time' => $slot['start'],
            'end_time' => $this->bookedEnd($service, $slot, (int) $quote['units']),
            'unit_price' => $quote['unit_price'],
            'base_amount' => $quote['base_amount'],
            // Add-ons and the customer's choices (size, flavour...), as agreed at booking time.
            'options' => array_merge($quote['options'], array_map(fn ($c) => [
                'key' => $c['group'].':'.$c['key'],
                'name' => $c['group_name'].': '.$c['name'],
                'name_ar' => ($c['group_name_ar'] ?? $c['group_name']).': '.($c['name_ar'] ?? $c['name']),
                'price' => $c['price'],
            ], $quote['choices'] ?? [])),
            'subtotal' => Money::format($subtotal),
            'discount_amount' => Money::format($discount),
            'provider_discount_amount' => Money::format($providerDiscount),
            'delivery_fee' => Money::format(Money::toFils($quote['delivery_fee'])),
            'total' => Money::format(Money::toFils($quote['total'])),
            'commission_rate' => $rate,
            'commission_amount' => Money::format($this->pricing->commissionFils($subtotal, $discount, $providerDiscount, $rate)),
            'delivery_area' => $quote['delivery_area'],
            'event_address' => $address ?? $item->event_address,
            'notes' => $item->notes,
            'event_end_time' => $details['event_end_time'] ?? null,
            'location_lat' => $details['location_lat'] ?? null,
            'location_lng' => $details['location_lng'] ?? null,
        ];
    }

    /**
     * When the booking ends. Hourly services (photography) last the hours the customer booked,
     * which must end by closing time (working hours); other services have only a start time.
     */
    private function bookedEnd(Service $service, array $slot, int $hours): ?string
    {
        if (! $service->isHourly()) {
            return null;
        }
        $start = CarbonImmutable::createFromFormat('H:i', substr($slot['start'], 0, 5));
        $close = CarbonImmutable::createFromFormat('H:i', AvailabilityService::hours()['close']);
        $maxHours = max(0, intdiv((int) $start->diffInMinutes($close, false), 60));
        if ($hours > $maxHours) {
            throw ValidationException::withMessages(['quantity' => __(':service can be booked for up to :n hours at this time.', ['service' => Localized::name($service), 'n' => $maxHours])]);
        }

        return $start->addHours($hours)->format('H:i');
    }

    /** Saves one paid booking from its plan (confirmed, or cancelled when its time was taken). */
    private function createOrder(CheckoutAttempt $attempt, array $plan, string $status, ?string $reason = null): Order
    {
        $now = now();
        $order = new Order([
            'customer_id' => $attempt->customer_id,
            'event_address' => $plan['event_address'],
            'delivery_area' => $plan['delivery_area'],
            'notes' => $plan['notes'],
        ]);
        $order->forceFill([
            'order_reference' => $plan['reference'],
            'checkout_group' => $attempt->checkout_group,
            'vendor_id' => $plan['vendor_id'],
            'delivery_fee' => $plan['delivery_fee'],
            'subtotal' => $plan['subtotal'],
            'discount_amount' => $plan['discount_amount'],
            'provider_discount_amount' => $plan['provider_discount_amount'],
            'total_amount' => $plan['total'],
            'commission_rate' => $plan['commission_rate'],
            'commission_amount' => $plan['commission_amount'],
            'status' => $status,
            'payment_status' => 'paid',
            'paid_at' => $now,
            'active_at' => $status === Order::STATUS_ACTIVE ? $now : null, // paid: waiting to be prepared
            'cancelled_at' => $status === Order::STATUS_CANCELLED ? $now : null,
            'cancellation_reason' => $reason,
            'event_end_time' => $plan['event_end_time'],
            'location_lat' => $plan['location_lat'],
            'location_lng' => $plan['location_lng'],
        ])->save();

        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $plan['service_id'],
            'package_id' => $plan['package_id'],
            'service_name_snapshot' => $plan['service_name'],
            'pricing_method_snapshot' => $plan['pricing_method'],
            'quantity' => $plan['units'],
            'guest_count' => $plan['guest_count'],
            'event_date' => $plan['event_date'],
            'start_time' => $plan['start_time'].':00',
            'end_time' => $plan['end_time'] ? $plan['end_time'].':00' : null, // only hourly services have an end
            'unit_price_snapshot' => $plan['unit_price'],
            'total_price_snapshot' => $plan['base_amount'],
            'options_snapshot' => $plan['options'],
        ]);

        return $order->load('item.service');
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
            $attempt = CheckoutAttempt::where('stripe_session_id', $session->id)->lockForUpdate()->first();
            if (! $attempt) {
                return false;
            }
            if ($attempt->status === CheckoutAttempt::STATUS_PAID) {
                return true; // already recorded (the webhook and the return page can both arrive)
            }

            // The amount Stripe collected must equal what we asked for (each booking converted on its own, like the line items).
            $expected = array_sum(array_map(fn ($b) => StripeAmount::fromFils(Money::toFils($b['total'])), $attempt->bookings ?? []));
            if ($expected !== (int) $session->amount_total) {
                Log::warning('Stripe amount mismatch', ['session' => $session->id, 'amount_total' => $session->amount_total]);

                return false;
            }

            $paymentIntent = is_string($session->payment_intent) ? $session->payment_intent : null;
            $attempt->forceFill(['status' => CheckoutAttempt::STATUS_PAID, 'paid_at' => now(), 'failure_reason' => null])->save();

            foreach ($attempt->bookings as $plan) {
                // Lock the provider, then the service, so two payments for the last place
                // (of the service, or of the provider's daily/weekly limit) are decided one after the other.
                // Always provider first, then service: the same order everywhere avoids deadlocks.
                User::whereKey($plan['vendor_id'])->lockForUpdate()->first();
                $service = Service::with('vendor')->whereKey($plan['service_id'])->lockForUpdate()->first();

                if ($service && $this->slotStillFree($service, $plan['event_date'], $plan['start_time'])) {
                    $order = $this->createOrder($attempt, $plan, Order::STATUS_ACTIVE);
                    $this->recordPayment($order, $session->id, $paymentIntent);
                    $this->confirm($order);
                } else {
                    $reason = 'The time was booked by another customer before this payment completed.';
                    $order = $this->createOrder($attempt, $plan, Order::STATUS_CANCELLED, $reason);
                    $this->refund($order, $this->recordPayment($order, $session->id, $paymentIntent), $reason);
                }
            }

            // The paid lines leave the bag; lines that were not part of this payment stay.
            CartItem::where('user_id', $attempt->customer_id)->whereIn('id', $attempt->cart_item_ids ?? [])->delete();

            return true;
        });
    }

    /** A Stripe page expired or its payment failed: that attempt is closed and the bag stays as it is. */
    public function recordFailed(Session $session, string $reason): void
    {
        CheckoutAttempt::where('stripe_session_id', $session->id)
            ->where('status', CheckoutAttempt::STATUS_OPEN)
            ->update([
                'status' => $session->status === 'expired' ? CheckoutAttempt::STATUS_EXPIRED : CheckoutAttempt::STATUS_FAILED,
                'failure_reason' => $reason,
                'updated_at' => now(),
            ]);
    }

    /** When the customer comes back from Stripe, ask Stripe directly (works even before the webhook arrives). */
    public function reconcile(User $customer, string $group, ?string $sessionId = null): void
    {
        $sessionIds = CheckoutAttempt::where('customer_id', $customer->id)
            ->where('checkout_group', $group)
            ->where('status', CheckoutAttempt::STATUS_OPEN)
            ->whereNotNull('stripe_session_id')
            ->when($sessionId, fn ($q) => $q->where('stripe_session_id', $sessionId))
            ->pluck('stripe_session_id');

        foreach ($sessionIds as $id) {
            try {
                $this->recordPaid($this->stripe->retrieveCheckoutSession($id));
            } catch (ApiErrorException $e) {
                report($e);
            }
        }
    }

    /** The customer's payment for one booking (its share of the Stripe checkout). */
    private function recordPayment(Order $order, string $sessionId, ?string $paymentIntent): FinancialTransaction
    {
        return FinancialTransaction::create([
            'order_id' => $order->id,
            'type' => FinancialTransaction::TYPE_CUSTOMER_PAYMENT,
            'amount' => $order->total_amount,
            'currency' => config('fiesta.currency'),
            'status' => 'paid',
            'payment_method' => 'stripe',
            'stripe_session_id' => $sessionId,
            'stripe_payment_intent_id' => $paymentIntent,
            'paid_at' => now(),
        ]);
    }

    // ---------------------------------------------------------------------

    private function confirm(Order $order): void
    {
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
    private function refund(Order $order, FinancialTransaction $payment, string $reason): void
    {
        $fils = Money::toFils($payment->amount);
        $refundId = null;
        $error = null;

        try {
            $refundId = $this->stripe->refund((string) $payment->stripe_payment_intent_id, $fils, 'fiesta-refund-'.$payment->id);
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

        // The money is back with the customer; if Stripe refused, the booking stays "paid" until Fiesta refunds it.
        if ($refundId) {
            $order->forceFill(['payment_status' => 'refunded'])->save();
        }
    }

    private function openStripePage(User $customer, CheckoutAttempt $attempt, CarbonImmutable $expiresAt): Session
    {
        $lineItems = array_map(function (array $plan) {
            $fils = Money::toFils($plan['total']);
            if (StripeAmount::isDinar() && $fils % 10 !== 0) {
                // Stripe charges JOD in multiples of 10 fils (0.010 JOD).
                throw ValidationException::withMessages(['payment' => __('This amount cannot be charged online. Please contact Fiesta support.')]);
            }

            return [
                'quantity' => 1,
                'price_data' => [
                    'currency' => StripeAmount::currency(),
                    'unit_amount' => StripeAmount::fromFils($fils),
                    'product_data' => [
                        'name' => $plan['service_name'],
                        'description' => sprintf('%s · %s %s · %s', $plan['reference'], $plan['event_date'], $plan['start_time'], $plan['delivery_area']),
                    ],
                ],
            ];
        }, $attempt->bookings);

        $frontend = config('fiesta.frontend_url');
        $group = $attempt->checkout_group;

        $session = $this->stripe->createCheckoutSession([
            'mode' => 'payment',
            'line_items' => $lineItems,
            'customer_email' => $customer->email,
            'client_reference_id' => $group,
            'metadata' => ['fiesta_checkout_group' => $group, 'fiesta_customer_id' => (string) $customer->id],
            'payment_intent_data' => ['metadata' => ['fiesta_checkout_group' => $group]],
            'expires_at' => $expiresAt->getTimestamp(),
            'success_url' => $frontend.'/purchases?checkout='.$group.'&session_id={CHECKOUT_SESSION_ID}',
            // Not paid: back to the bag, which still holds every line.
            'cancel_url' => $frontend.'/bag?payment=cancelled',
        ], 'fiesta-'.$group);

        $attempt->forceFill(['stripe_session_id' => $session->id])->save();

        return $session;
    }

    /** Closes the customer's open Stripe pages; a page that was paid in the meantime is recorded instead. */
    private function closeOpenPages(User $customer): void
    {
        $sessionIds = CheckoutAttempt::where('customer_id', $customer->id)
            ->where('status', CheckoutAttempt::STATUS_OPEN)
            ->whereNotNull('stripe_session_id')
            ->pluck('stripe_session_id');

        foreach ($sessionIds as $id) {
            try {
                $this->recordFailed($this->stripe->expireCheckoutSession($id), 'Replaced by a new payment page.');
            } catch (ApiErrorException) {
                // The page could not be closed (for example it was just paid): check it instead.
                $session = $this->stripe->retrieveCheckoutSession($id);
                if (! $this->recordPaid($session)) {
                    $this->recordFailed($session, 'Replaced by a new payment page.');
                }
            }
        }
    }

    /** Free = not taken by bookings that are going ahead (an open payment page never counts). */
    private function slotStillFree(Service $service, string $date, string $start): bool
    {
        return $this->availability->isSlotBookable($service, CarbonImmutable::parse($date, config('fiesta.timezone')), $start);
    }

    /** Stripe requires a Checkout page to stay open at least 30 minutes. */
    private function pageExpiry(): CarbonImmutable
    {
        return CarbonImmutable::now()->addMinutes(max(30, (int) config('fiesta.payment_page_minutes')))->addMinute();
    }
}
