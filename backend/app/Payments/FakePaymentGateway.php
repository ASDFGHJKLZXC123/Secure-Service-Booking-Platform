<?php

namespace App\Payments;

use Illuminate\Support\Str;

class FakePaymentGateway implements PaymentGateway
{
    public function createCustomer(string $email, array $meta = []): string
    {
        return 'fake_cus_'.Str::uuid();
    }

    public function charge(
        int $amountInCents,
        string $currency,
        string $paymentMethodToken,
        array $meta = [],
        ?string $customerReference = null,
    ): PaymentGatewayResult {
        if ($paymentMethodToken === 'pm_fail') {
            return new PaymentGatewayResult(
                status: 'failed',
                reference: 'fake_fail_'.Str::uuid(),
                failureReason: 'Simulated payment failure.',
                meta: $meta,
            );
        }

        return new PaymentGatewayResult(
            status: 'succeeded',
            reference: 'fake_success_'.Str::uuid(),
            meta: $meta,
        );
    }

    public function refund(
        string $reference,
        int $amountInCents,
        string $currency,
        array $meta = [],
    ): PaymentGatewayResult {
        return new PaymentGatewayResult(
            status: 'refunded',
            reference: 'fake_refund_'.Str::uuid(),
            meta: array_merge($meta, ['original_reference' => $reference]),
        );
    }
}
