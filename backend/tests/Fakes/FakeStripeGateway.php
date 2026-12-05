<?php

namespace Tests\Fakes;

use App\Services\Payments\StripeGateway;
use Stripe\Checkout\Session;

/** Records what would be sent to Stripe and returns realistic Checkout Session objects. */
class FakeStripeGateway extends StripeGateway
{
    /** @var array<string, array> */
    public array $sessions = [];
    public array $created = [];
    public array $expired = [];
    public bool $configured = true;

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function createCheckoutSession(array $params, string $idempotencyKey): Session
    {
        $id = 'cs_test_'.(count($this->sessions) + 1);
        $this->created[] = ['params' => $params, 'key' => $idempotencyKey];

        $this->sessions[$id] = [
            'id' => $id,
            'object' => 'checkout.session',
            'url' => 'https://checkout.stripe.com/c/pay/'.$id,
            'status' => 'open',
            'payment_status' => 'unpaid',
            'currency' => $params['line_items'][0]['price_data']['currency'] ?? 'jod', // like Stripe: the line items' currency
            'livemode' => false,
            'amount_total' => array_sum(array_map(fn ($l) => $l['price_data']['unit_amount'] * $l['quantity'], $params['line_items'])),
            'payment_intent' => null,
            'metadata' => $params['metadata'],
        ];

        return Session::constructFrom($this->sessions[$id]);
    }

    public function retrieveCheckoutSession(string $sessionId): Session
    {
        return Session::constructFrom($this->sessions[$sessionId]);
    }

    public function expireCheckoutSession(string $sessionId): Session
    {
        $this->expired[] = $sessionId;
        $this->sessions[$sessionId]['status'] = 'expired';

        return Session::constructFrom($this->sessions[$sessionId]);
    }

    public array $refunds = [];

    /** When true, Stripe refuses refunds (to test the "pending refund" path). */
    public bool $failRefunds = false;

    public function refund(string $paymentIntentId, int $amountFils, string $idempotencyKey): string
    {
        if ($this->failRefunds) {
            throw new \RuntimeException('Stripe refused the refund.');
        }

        $this->refunds[] = ['payment_intent' => $paymentIntentId, 'amount' => $amountFils];

        return 're_test_'.count($this->refunds);
    }

    /** Simulates the customer paying on the Stripe page. */
    public function markPaid(string $sessionId, ?int $amountOverride = null): array
    {
        $this->sessions[$sessionId]['status'] = 'complete';
        $this->sessions[$sessionId]['payment_status'] = 'paid';
        $this->sessions[$sessionId]['payment_intent'] = 'pi_test_'.$sessionId;
        if ($amountOverride !== null) {
            $this->sessions[$sessionId]['amount_total'] = $amountOverride;
        }

        return $this->sessions[$sessionId];
    }
}
