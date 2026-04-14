<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProviderWorkflowApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-04-20 09:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_provider_can_see_dashboard_requests_and_manage_booking_statuses(): void
    {
        [$customer, $provider, $service] = $this->fixture();

        $pendingBooking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-21 09:00:00'),
            'ends_at' => Carbon::parse('2026-04-21 10:00:00'),
            'status' => BookingStatus::Pending,
        ]);

        $confirmedBooking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-21 11:00:00'),
            'ends_at' => Carbon::parse('2026-04-21 12:00:00'),
            'status' => BookingStatus::Confirmed,
        ]);

        Sanctum::actingAs($provider);

        $this->getJson('/api/v1/provider/dashboard')
            ->assertOk()
            ->assertJsonPath('summary.pending_requests', 1)
            ->assertJsonPath('summary.confirmed_bookings', 1);

        $this->getJson('/api/v1/provider/requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $pendingBooking->id);

        $this->getJson("/api/v1/provider/bookings/{$pendingBooking->id}")
            ->assertOk()
            ->assertJsonPath('data.customer.id', $customer->id);

        $this->postJson("/api/v1/provider/bookings/{$pendingBooking->id}/accept")
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);

        $this->postJson("/api/v1/provider/bookings/{$confirmedBooking->id}/reject")
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value);

        $this->patchJson("/api/v1/provider/bookings/{$pendingBooking->id}/status", [
            'status' => BookingStatus::Completed->value,
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Completed->value);
    }

    public function test_provider_can_block_time_and_blocked_time_removes_available_slots(): void
    {
        [$customer, $provider, $service] = $this->fixture();

        Sanctum::actingAs($provider);

        $blockResponse = $this->postJson('/api/v1/provider/blocked-times', [
            'starts_at' => '2026-04-21T09:00:00Z',
            'ends_at' => '2026-04-21T11:00:00Z',
            'reason' => 'Personal appointment',
        ])
            ->assertCreated()
            ->assertJsonPath('blocked_window.reason', 'Personal appointment');

        $blockedWindowId = $blockResponse->json('blocked_window.id');

        $slotResponse = $this->getJson("/api/v1/booking-slots?provider_id={$provider->id}&service_id={$service->id}&date=2026-04-21")
            ->assertOk();

        $slotResponse->assertJsonMissing(['starts_at' => '2026-04-21T09:00:00+00:00']);
        $slotResponse->assertJsonMissing(['starts_at' => '2026-04-21T10:00:00+00:00']);

        $this->deleteJson("/api/v1/provider/blocked-times/{$blockedWindowId}")
            ->assertOk();

        $this->getJson("/api/v1/booking-slots?provider_id={$provider->id}&service_id={$service->id}&date=2026-04-21")
            ->assertOk()
            ->assertJsonFragment(['starts_at' => '2026-04-21T09:00:00+00:00']);
    }

    public function test_customer_sees_provider_side_booking_updates(): void
    {
        [$customer, $provider, $service] = $this->fixture();

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-21 09:00:00'),
            'ends_at' => Carbon::parse('2026-04-21 10:00:00'),
            'status' => BookingStatus::Pending,
        ]);

        Sanctum::actingAs($provider);

        $this->postJson("/api/v1/provider/bookings/{$booking->id}/accept")
            ->assertOk();

        Sanctum::actingAs($customer);

        $this->getJson("/api/v1/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.status', BookingStatus::Confirmed->value);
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
            'name' => 'Workflow Provider',
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Workflow Studio',
            'city' => 'Los Angeles',
        ]);

        $category = ServiceCategory::factory()->create();
        $service = Service::factory()->create([
            'category_id' => $category->id,
            'duration_minutes' => 60,
        ]);

        $provider->services()->sync([
            $service->id => ['custom_price' => 95, 'is_active' => true],
        ]);

        $provider->availability()->createMany([
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
            ['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
        ]);

        return [$customer, $provider, $service];
    }
}
