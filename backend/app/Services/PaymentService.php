<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\User;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly NotificationService $notificationService,
    )
    {
    }

    public function attemptPayment(Booking $booking, string $paymentMethodToken, User $customer): Payment
    {
        if ($booking->status === BookingStatus::Cancelled) {
            throw ValidationException::withMessages([
                'booking' => ['Cancelled bookings cannot be paid.'],
            ]);
        }

        if ($booking->payments()->where('status', PaymentStatus::Succeeded)->exists()) {
            throw ValidationException::withMessages([
                'booking' => ['This booking has already been paid.'],
            ]);
        }

        if (! $customer->payment_gateway_customer_id) {
            $customer->payment_gateway_customer_id = $this->gateway->createCustomer(
                $customer->email,
                ['user_id' => (string) $customer->id],
            );
            $customer->saveQuietly();
        }

        $result = $this->gateway->charge(
            amountInCents: (int) round($booking->total_amount * 100),
            currency: $booking->currency,
            paymentMethodToken: $paymentMethodToken,
            meta: ['booking_id' => (string) $booking->id],
            customerReference: $customer->payment_gateway_customer_id,
        );

        return DB::transaction(function () use ($booking, $result): Payment {
            $payment = Payment::query()->create([
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'gateway' => config('payment.driver'),
                'gateway_reference' => $result->reference,
                'amount' => $booking->total_amount,
                'currency' => $booking->currency,
                'status' => match ($result->status) {
                    'succeeded' => PaymentStatus::Succeeded,
                    'failed' => PaymentStatus::Failed,
                    default => PaymentStatus::Pending,
                },
                'failure_reason' => $result->failureReason,
                'paid_at' => $result->status === 'succeeded' ? now() : null,
                'meta' => $result->meta,
            ]);

            if ($payment->status === PaymentStatus::Succeeded) {
                $booking->status = BookingStatus::Confirmed;
                $booking->save();
                $this->notificationService->sendBookingConfirmed(
                    $booking->fresh()->load(['service', 'provider.providerProfile', 'customer'])
                );
            }

            return $payment->fresh();
        });
    }

    public function refundForCancellation(Booking $booking, ?string $reason = null): ?Payment
    {
        $payment = $booking->payments()
            ->where('status', PaymentStatus::Succeeded)
            ->latest('paid_at')
            ->first();

        if (! $payment) {
            return null;
        }

        $refundHours = (int) config('payment.refund_cutoff_hours', 24);

        if ($booking->starts_at->lessThan(now()->addHours($refundHours))) {
            return null;
        }

        $result = $this->gateway->refund(
            reference: $payment->gateway_reference,
            amountInCents: (int) round($payment->amount * 100),
            currency: $payment->currency,
            meta: ['booking_id' => (string) $booking->id],
        );

        if ($result->status !== 'refunded') {
            $payment->update([
                'failure_reason' => $result->failureReason,
            ]);

            return $payment->fresh();
        }

        $payment->update([
            'status' => PaymentStatus::Refunded,
            'refund_reason' => $reason,
            'refunded_at' => now(),
            'meta' => array_merge($payment->meta ?? [], $result->meta),
        ]);

        return $payment->fresh();
    }
}
