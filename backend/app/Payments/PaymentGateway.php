<?php

namespace App\Payments;

class PaymentGatewayResult
{
    public function __construct(
        public readonly string $status,
        public readonly string $reference,
        public readonly ?string $failureReason = null,
        public readonly array $meta = [],
    ) {
    }
}

interface PaymentGateway
{
    /**
     * Create a reusable customer record in the payment gateway.
     * Returns the gateway's customer reference (e.g. Stripe cus_xxx).
     */
    public function createCustomer(string $email, array $meta = []): string;

    public function charge(
        int $amountInCents,
        string $currency,
        string $paymentMethodToken,
        array $meta = [],
        ?string $customerReference = null,
    ): PaymentGatewayResult;

    public function refund(
        string $reference,
        int $amountInCents,
        string $currency,
        array $meta = [],
    ): PaymentGatewayResult;
}
