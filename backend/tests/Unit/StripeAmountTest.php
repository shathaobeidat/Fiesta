<?php

namespace Tests\Unit;

use App\Support\StripeAmount;
use Tests\TestCase;

/** Stripe is charged in USD at a fixed rate; bookings stay in JOD (approved 2026-12-04). */
class StripeAmountTest extends TestCase
{
    public function test_dinar_is_converted_to_cents_at_the_configured_rate(): void
    {
        config(['fiesta.stripe_currency' => 'usd', 'fiesta.stripe_rate' => 1.41]);

        $this->assertSame('usd', StripeAmount::currency());
        $this->assertSame(23688, StripeAmount::fromFils(168000)); // 168.000 JOD
        $this->assertSame(13818, StripeAmount::fromFils(98000));  // 98.000 JOD
        $this->assertSame(706, StripeAmount::fromFils(5005));     // 5.005 JOD → 7.057 → 7.06 USD
        $this->assertSame('138.18', StripeAmount::format(98000));
    }

    public function test_no_conversion_when_stripe_charges_dinar(): void
    {
        config(['fiesta.stripe_currency' => 'JOD']);

        $this->assertTrue(StripeAmount::isDinar());
        $this->assertSame(98000, StripeAmount::fromFils(98000));
        $this->assertSame('98.000', StripeAmount::format(98000));
    }
}
