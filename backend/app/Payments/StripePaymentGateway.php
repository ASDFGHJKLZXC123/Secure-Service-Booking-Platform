<?php

namespace App\Payments;

use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;

class StripePaymentGateway implements PaymentGateway
{
    public function __construct(private readonly StripeClient $stripe)
    {
    }

    public function createCustomer(string $email, array $meta = []): string
    {
        $customer = $this->stripe->customers->create([
            'email' => $email,
            'metadata' => $meta,
        ]);

        return $customer->id;
    }

    public function charge(
        int $amountInCents,
        string $currency,
        string $paymentMethodToken,
        array $meta = [],
        ?string $customerReference = null,
    ): PaymentGatewayResult {
        try {
            $params = [
                'amount' => $amountInCents,
                'currency' => strtolower($currency),
                'confirm' => true,
                'payment_method' => $paymentMethodToken,
                'metadata' => $meta,
                'automatic_payment_methods' => [
                    'enabled' => false,
                ],
            ];

            if ($customerReference) {
                $params['customer'] = $customerReference;
            }

            $intent = $this->stripe->paymentIntents->create($params);

            return new PaymentGatewayResult(
                status: $intent->status === PaymentIntent::STATUS_SUCCEEDED ? 'succeeded' : 'failed',
                reference: $intent->id,
                failureReason: $intent->last_payment_error?->message,
                meta: ['payment_intent_status' => $intent->status],
            );
        } catch (ApiErrorException $exception) {
            return new PaymentGatewayResult(
                status: 'failed',
                reference: 'stripe_error',
                failureReason: $exception->getMessage(),
                meta: $meta,
            );
        }
    }

    public function refund(
        string $reference,
        int $amountInCents,
        string $currency,
        array $meta = [],
    ): PaymentGatewayResult {
        try {
            $refund = $this->stripe->refunds->create([
                'payment_intent' => $reference,
                'amount' => $amountInCents,
                'metadata' => $meta,
            ]);

            return new PaymentGatewayResult(
                status: $refund->status === Refund::STATUS_SUCCEEDED ? 'refunded' : 'failed',
                reference: $refund->id,
                failureReason: $refund->failure_reason,
                meta: ['refund_status' => $refund->status],
            );
        } catch (ApiErrorException $exception) {
            return new PaymentGatewayResult(
                status: 'failed',
                reference: 'stripe_refund_error',
                failureReason: $exception->getMessage(),
                meta: $meta,
            );
        }
    }
}
