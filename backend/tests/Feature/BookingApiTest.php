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

class BookingApiTest extends TestCase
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

    public function test_customer_can_create_booking_and_see_history_and_detail(): void
    {
        [$customer, $provider, $service] = $this->bookingFixture();

        Sanctum::actingAs($customer);

        $createResponse = $this->postJson('/api/v1/bookings', [
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => '2026-04-21T09:00:00Z',
            'notes' => 'Please focus on shoulder tension.',
        ]);

        $bookingId = $createResponse->json('booking.id');

        $createResponse
            ->assertCreated()
            ->assertJsonPath('booking.status', BookingStatus::Pending->value)
            ->assertJsonPath('booking.provider.id', $provider->id)
            ->assertJsonPath('booking.service.id', $service->id);

        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'status' => BookingStatus::Pending->value,
        ]);

        $this->getJson('/api/v1/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.id', $bookingId);

        $this->getJson("/api/v1/bookings/{$bookingId}")
            ->assertOk()
            ->assertJsonPath('data.notes', 'Please focus on shoulder tension.');
    }

    public function test_only_available_slots_are_returned_and_double_booking_is_prevented(): void
    {
        [$customer, $provider, $service] = $this->bookingFixture();

        Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-21 09:00:00'),
            'ends_at' => Carbon::parse('2026-04-21 10:00:00'),
            'status' => BookingStatus::Confirmed,
        ]);

        $this->getJson("/api/v1/booking-slots?provider_id={$provider->id}&service_id={$service->id}&date=2026-04-21")
            ->assertOk()
            ->assertJsonMissing(['starts_at' => '2026-04-21T09:00:00+00:00']);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/bookings', [
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => '2026-04-21T09:00:00Z',
        ])->assertStatus(422);

        $this->postJson('/api/v1/bookings', [
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => '2026-04-21T18:00:00Z',
        ])->assertStatus(422);
    }

    public function test_customer_can_cancel_and_reschedule_within_rules(): void
    {
        [$customer, $provider, $service] = $this->bookingFixture();

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-22 09:00:00'),
            'ends_at' => Carbon::parse('2026-04-22 10:00:00'),
            'status' => BookingStatus::Confirmed,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/bookings/{$booking->id}/reschedule", [
            'starts_at' => '2026-04-22T10:00:00Z',
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Pending->value)
            ->assertJsonPath('booking.starts_at', '2026-04-22T10:00:00+00:00');

        $this->postJson("/api/v1/bookings/{$booking->id}/cancel", [
            'cancellation_reason' => 'Plans changed',
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Cancelled->value);
    }

    public function test_customer_cannot_change_booking_within_two_hours(): void
    {
        [$customer, $provider, $service] = $this->bookingFixture();

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-20 10:30:00'),
            'ends_at' => Carbon::parse('2026-04-20 11:30:00'),
            'status' => BookingStatus::Confirmed,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson("/api/v1/bookings/{$booking->id}/cancel")
            ->assertStatus(422);

        $this->postJson("/api/v1/bookings/{$booking->id}/reschedule", [
            'starts_at' => '2026-04-20T12:00:00Z',
        ])->assertStatus(422);
    }

    public function test_provider_can_view_assigned_bookings_and_update_status(): void
    {
        [$customer, $provider, $service] = $this->bookingFixture();

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => Carbon::parse('2026-04-21 11:00:00'),
            'ends_at' => Carbon::parse('2026-04-21 12:00:00'),
            'status' => BookingStatus::Pending,
        ]);

        Sanctum::actingAs($provider);

        $this->getJson('/api/v1/provider/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.id', $booking->id);

        $this->patchJson("/api/v1/provider/bookings/{$booking->id}/status", [
            'status' => BookingStatus::Confirmed->value,
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);

        $this->patchJson("/api/v1/provider/bookings/{$booking->id}/status", [
            'status' => BookingStatus::Completed->value,
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Completed->value);
    }

    /**
     * @return array{User, User, Service}
     */
    private function bookingFixture(): array
    {
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
        ]);

        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Booking Provider',
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Booking Studio',
            'city' => 'Los Angeles',
        ]);

        $category = ServiceCategory::factory()->create();
        $service = Service::factory()->create([
            'category_id' => $category->id,
            'name' => 'Focused Therapy Session',
            'duration_minutes' => 60,
        ]);

        $provider->services()->sync([
            $service->id => ['custom_price' => 99, 'is_active' => true],
        ]);

        $provider->availability()->createMany([
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
            ['day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
            ['day_of_week' => 3, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
        ]);

        return [$customer, $provider, $service];
    }
}
