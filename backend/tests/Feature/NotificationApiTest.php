<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\NotificationEventType;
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
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-04-20 09:00:00'));
        config()->set('payment.driver', 'fake');
        config()->set('payment.currency', 'usd');
        config()->set('notifications.mail_enabled', false);
        config()->set('notifications.reminder_minutes_before', 120);
        config()->set('notifications.reminder_window_minutes', 30);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_provider_gets_new_booking_notification_and_can_view_it_in_api(): void
    {
        [$customer, $provider, $service] = $this->fixture();

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/bookings', [
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => '2026-04-21T09:00:00Z',
            'notes' => 'Stage 7 booking',
        ])->assertCreated();

        $provider->refresh();
        $notification = $provider->notifications()->latest()->first();

        $this->assertNotNull($notification);
        $this->assertSame(NotificationEventType::NewBookingRequest->value, $notification->data['event_type']);

        Sanctum::actingAs($provider);

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('data.0.event_type', NotificationEventType::NewBookingRequest->value)
            ->assertJsonPath('data.0.booking.service_name', $service->name);
    }

    public function test_customer_gets_booking_confirmation_after_successful_payment(): void
    {
        [$customer, $provider, $booking] = $this->paidFixture();

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/payments/bookings/{$booking->id}/attempt", [
            'payment_method_token' => 'pm_success',
        ])->assertCreated();

        $customer->refresh();
        $provider->refresh();

        $this->assertSame(
            NotificationEventType::BookingConfirmed->value,
            $customer->notifications()->latest()->first()->data['event_type']
        );
        $this->assertSame(
            NotificationEventType::BookingConfirmed->value,
            $provider->notifications()->latest()->first()->data['event_type']
        );
    }

    public function test_both_sides_get_cancellation_and_reschedule_updates(): void
    {
        [$customer, $provider, $booking] = $this->confirmedFixture();

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/bookings/{$booking->id}/reschedule", [
            'starts_at' => '2026-04-21T10:00:00Z',
        ])->assertOk();

        $customer->refresh();
        $provider->refresh();

        $this->assertSame(
            NotificationEventType::BookingRescheduled->value,
            $customer->notifications()->latest()->first()->data['event_type']
        );
        $this->assertSame(
            NotificationEventType::BookingRescheduled->value,
            $provider->notifications()->latest()->first()->data['event_type']
        );

        $this->postJson("/api/v1/bookings/{$booking->id}/cancel", [
            'cancellation_reason' => 'Need to change plans.',
        ])->assertOk();

        $customer->refresh();
        $provider->refresh();
        $customerCancelledNotification = $customer->notifications
            ->firstWhere('data.event_type', NotificationEventType::BookingCancelled->value);
        $providerCancelledNotification = $provider->notifications
            ->firstWhere('data.event_type', NotificationEventType::BookingCancelled->value);

        $this->assertNotNull($customerCancelledNotification);
        $this->assertNotNull($providerCancelledNotification);

        $this->postJson("/api/v1/notifications/{$customerCancelledNotification->id}/read")
            ->assertOk();

        $this->assertNotNull($customer->fresh()->notifications()->find($customerCancelledNotification->id)?->read_at);
    }

    public function test_reminder_command_sends_notifications_before_appointment(): void
    {
        [$customer, $provider, $booking] = $this->confirmedFixture('2026-04-20 11:10:00');

        Artisan::call('notifications:send-reminders');

        $customer->refresh();
        $provider->refresh();
        $booking->refresh();

        $this->assertSame(
            NotificationEventType::BookingReminder->value,
            $customer->notifications()->latest()->first()->data['event_type']
        );
        $this->assertSame(
            NotificationEventType::BookingReminder->value,
            $provider->notifications()->latest()->first()->data['event_type']
        );
        $this->assertNotNull($booking->reminder_sent_at);
    }

    /**
     * @return array{User, User, Service}
     */
    private function fixture(): array
    {
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
        ]);

        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Notify Provider',
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Notify Studio',
            'city' => 'Los Angeles',
        ]);

        $category = ServiceCategory::factory()->create();
        $service = Service::factory()->create([
            'category_id' => $category->id,
            'name' => 'Notification Massage',
            'duration_minutes' => 60,
            'base_price' => 80,
        ]);

        $provider->services()->sync([
            $service->id => ['custom_price' => 95, 'is_active' => true],
        ]);

        $provider->availability()->createMany([
            [
                'day_of_week' => 1,
                'start_time' => '09:00',
                'end_time' => '17:00',
                'is_active' => true,
            ],
            [
                'day_of_week' => 2,
                'start_time' => '09:00',
                'end_time' => '17:00',
                'is_active' => true,
            ],
        ]);

        return [$customer, $provider, $service];
    }

    /**
     * @return array{User, User, Booking}
     */
    private function paidFixture(): array
    {
        [$customer, $provider, $service] = $this->fixture();

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-21 09:00:00'),
            'ends_at' => Carbon::parse('2026-04-21 10:00:00'),
            'total_amount' => 95,
            'currency' => 'usd',
            'status' => BookingStatus::Pending,
        ]);

        return [$customer, $provider, $booking];
    }

    /**
     * @return array{User, User, Booking}
     */
    private function confirmedFixture(string $startsAt = '2026-04-21 09:00:00'): array
    {
        [$customer, $provider, $booking] = $this->paidFixture();

        Payment::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'gateway' => 'fake',
            'gateway_reference' => 'fake_confirmed_payment',
            'amount' => 95,
            'currency' => 'usd',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        $booking->update([
            'starts_at' => Carbon::parse($startsAt),
            'ends_at' => Carbon::parse($startsAt)->copy()->addHour(),
            'status' => BookingStatus::Confirmed,
        ]);

        return [$customer, $provider, $booking->fresh()];
    }
}
