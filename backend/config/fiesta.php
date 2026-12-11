<?php

/*
|--------------------------------------------------------------------------
| Fiesta platform settings (approved business rules, 2026-12-02)
|--------------------------------------------------------------------------
|
| Defined in code (or .env), not editable from a dashboard in this version.
| Every booking stores its own snapshot of the commission, so changing a
| value here never alters existing bookings.
|
*/

return [

    // Platform commission, in percent (approved 2026-12-02: 10%).
    // Basis: the service amount after discount (subtotal − discount).
    // The delivery fee is EXCLUDED: it goes to the provider in full.
    'commission_rate' => (float) env('FIESTA_COMMISSION_RATE', 10),

    // Categories booked by the hour (approved 2026-12-11): the price is the hourly rate and the
    // customer chooses the number of hours instead of guests. Matched by the category's slug.
    'hourly_categories' => ['photography'],

    // Weekly times were removed (2026-12-11): every provider can be booked every day within these
    // hours (Amman time), unless the date is blocked or a booking limit is reached.
    'working_hours' => ['open' => '10:00', 'close' => '23:00'],

    // All prices and payments are in Jordanian Dinar (3 decimal places).
    'currency' => env('FIESTA_CURRENCY', 'JOD'),

    // What Stripe charges (approved 2026-12-04): the Stripe account cannot charge JOD, so the card is
    // charged in this currency at a fixed rate (units per 1 JOD; the dinar is pegged at about 1.41 USD).
    // Set FIESTA_STRIPE_CURRENCY=jod if the Stripe account can charge dinar directly.
    'stripe_currency' => env('FIESTA_STRIPE_CURRENCY', 'usd'),
    'stripe_rate' => (float) env('FIESTA_STRIPE_RATE', 1.41),

    // Business timezone: "today", advance notice and slots are calculated in Amman time.
    'timezone' => env('FIESTA_TIMEZONE', 'Asia/Amman'),

    // How long a Stripe payment page stays open (Stripe's minimum is 30 minutes).
    // Approved rule: an unpaid booking reserves NOTHING. The slot is taken only when
    // the payment succeeds; if it was taken meanwhile, the payment is refunded automatically.
    // The customer may open a new payment page as many times as they like.
    'payment_page_minutes' => (int) env('FIESTA_PAYMENT_PAGE_MINUTES', 30),

    // The React app: Stripe sends the customer back here after paying or cancelling.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5175'), '/'),

];
