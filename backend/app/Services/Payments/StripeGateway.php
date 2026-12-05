<?php

namespace App\Services\Payments;

use App\Support\StripeAmount;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

/**
 * The only class that talks to Stripe. Everything else works with our own data,
 * which keeps the booking logic testable (tests swap this class for a fake).
 *
 * This project runs Stripe in sandbox (test) mode only: live keys are refused.
 */
class StripeGateway
{
    private ?StripeClient $client = null;

    public function isConfigured(): bool
    {
        return str_starts_with((string) config('services.stripe.secret'), 'sk_test_');
    }

    public function createCheckoutSession(array $params, string $idempotencyKey): Session
    {
        return $this->client()->checkout->sessions->create($params, ['idempotency_key' => $idempotencyKey]);
    }

    public function retrieveCheckoutSession(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId);
    }

    public function expireCheckoutSession(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->expire($sessionId);
    }

    /**
     * Returns part (or all) of a payment to the customer's card. Amount in fils; it is converted to the
     * charge currency exactly like the original line item (StripeAmount). Returns the refund id.
     */
    public function refund(string $paymentIntentId, int $amountFils, string $idempotencyKey): string
    {
        $refund = $this->client()->refunds->create(
            ['payment_intent' => $paymentIntentId, 'amount' => StripeAmount::fromFils($amountFils), 'reason' => 'requested_by_customer'],
            ['idempotency_key' => $idempotencyKey]
        );

        return $refund->id;
    }

    private function client(): StripeClient
    {
        if (! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'payment' => __('Online payment is not configured yet. Please try again later.'),
            ]);
        }

        return $this->client ??= new StripeClient((string) config('services.stripe.secret'));
    }
}
