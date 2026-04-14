<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-04-20 09:00:00'));
        config()->set('payment.driver', 'fake');
        config()->set('payment.currency', 'usd');
        config()->set('payment.refund_cutoff_hours', 24);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_customer_can_pay_successfully_and_booking_becomes_confirmed(): void
    {
        [$customer, $booking] = $this->bookingFixture();

        Sanctum::actingAs($customer);

        $response = $this->postJson("/api/v1/payments/bookings/{$booking->id}/attempt", [
            'payment_method_token' => 'pm_success',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('payment.status', PaymentStatus::Succeeded->value)
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value)
            ->assertJsonPath('booking.latest_payment.status', PaymentStatus::Succeeded->value)
            ->assertJsonPath('booking.total_amount', 99);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'status' => PaymentStatus::Succeeded->value,
            'amount' => 99.00,
            'currency' => 'usd',
        ]);

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Confirmed->value,
        ]);
    }

    public function test_failed_payments_are_stored_and_booking_stays_pending(): void
    {
        [$customer, $booking] = $this->bookingFixture();

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/payments/bookings/{$booking->id}/attempt", [
            'payment_method_token' => 'pm_fail',
        ])
            ->assertOk()
            ->assertJsonPath('payment.status', PaymentStatus::Failed->value)
            ->assertJsonPath('payment.failure_reason', 'Simulated payment failure.')
            ->assertJsonPath('booking.status', BookingStatus::Pending->value);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'status' => PaymentStatus::Failed->value,
        ]);
    }

    public function test_customer_can_view_payment_history_and_details(): void
    {
        [$customer, $booking] = $this->bookingFixture();

        $payment = Payment::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'gateway' => 'fake',
            'gateway_reference' => 'fake_payment_history',
            'amount' => 99,
            'currency' => 'usd',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.booking.service_name', $booking->service->name);

        $this->getJson("/api/v1/payments/{$payment->id}")
            ->assertOk()
            ->assertJsonPath('data.status', PaymentStatus::Succeeded->value)
            ->assertJsonPath('data.booking.id', $booking->id);
    }

    public function test_cancellation_refunds_paid_bookings_before_cutoff(): void
    {
        [$customer, $booking] = $this->bookingFixture('2026-04-22 09:00:00');

        Payment::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'gateway' => 'fake',
            'gateway_reference' => 'fake_charge_for_refund',
            'amount' => 99,
            'currency' => 'usd',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        $booking->update([
            'status' => BookingStatus::Confirmed,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/bookings/{$booking->id}/cancel", [
            'cancellation_reason' => 'Need to reschedule next week.',
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value)
            ->assertJsonPath('booking.latest_payment.status', PaymentStatus::Refunded->value);

        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'status' => PaymentStatus::Refunded->value,
            'refund_reason' => 'Need to reschedule next week.',
        ]);
    }

    public function test_provider_cannot_confirm_unpaid_non_zero_booking(): void
    {
        [$customer, $booking] = $this->bookingFixture();

        Sanctum::actingAs($booking->provider);

        $this->postJson("/api/v1/provider/bookings/{$booking->id}/accept")
            ->assertStatus(422)
            ->assertJsonPath('errors.status.0', 'This booking cannot be confirmed until payment succeeds.');

        $this->assertDatabaseHas('bookings', [
            'id' => $booking->id,
            'status' => BookingStatus::Pending->value,
        ]);
    }

    /**
     * @return array{User, Booking}
     */
    private function bookingFixture(string $startsAt = '2026-04-21 09:00:00'): array
    {
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
        ]);

        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Paid Provider',
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Paid Provider Studio',
            'city' => 'Los Angeles',
        ]);

        $category = ServiceCategory::factory()->create();
        $service = Service::factory()->create([
            'category_id' => $category->id,
            'name' => 'Recovery Massage',
            'duration_minutes' => 60,
            'base_price' => 89,
        ]);

        $provider->services()->sync([
            $service->id => ['custom_price' => 99, 'is_active' => true],
        ]);

        $starts = Carbon::parse($startsAt);
        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
            'total_amount' => 99,
            'currency' => 'usd',
            'status' => BookingStatus::Pending,
        ]);

        return [$customer, $booking->load('provider', 'service')];
    }
}
