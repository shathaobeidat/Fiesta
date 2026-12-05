<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Booking\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * POST /api/stripe/webhook
 * Stripe calls this after a payment. The signature proves the call really came
 * from Stripe; without a valid signature nothing is changed.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request, CheckoutService $checkout): Response
    {
        $secret = (string) config('services.stripe.webhook_secret');
        abort_if($secret === '', 503, 'Stripe webhook is not configured.');

        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), $secret);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response('Invalid Stripe signature.', 400);
        }

        $session = $event->data->object;

        match ($event->type) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $checkout->recordPaid($session),
            'checkout.session.async_payment_failed' => $checkout->recordFailed($session, 'The payment failed.'),
            'checkout.session.expired' => $checkout->recordFailed($session, 'The payment page expired.'),
            default => null,
        };

        return response()->noContent();
    }
}
