<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\ProviderProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReviewApiTest extends TestCase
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

    public function test_customer_can_leave_review_only_for_completed_booking_and_it_is_tied_correctly(): void
    {
        [$customer, $provider, $service, $booking] = $this->fixture(BookingStatus::Completed);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/reviews', [
            'booking_id' => $booking->id,
            'rating' => 5,
            'comment' => 'Excellent service and on time.',
        ])
            ->assertCreated()
            ->assertJsonPath('review.booking_id', $booking->id)
            ->assertJsonPath('review.rating', 5)
            ->assertJsonPath('review.service.id', $service->id)
            ->assertJsonPath('review.provider.id', $provider->id);

        $this->assertDatabaseHas('reviews', [
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'rating' => 5,
        ]);

        $this->getJson('/api/v1/reviews')
            ->assertOk()
            ->assertJsonPath('data.0.booking_id', $booking->id);

        $this->getJson("/api/v1/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('data.review.rating', 5);
    }

    public function test_customer_cannot_review_booking_before_completion_or_review_twice(): void
    {
        [$customer, , , $pendingBooking] = $this->fixture(BookingStatus::Confirmed);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/reviews', [
            'booking_id' => $pendingBooking->id,
            'rating' => 4,
            'comment' => 'Too early to review.',
        ])->assertStatus(422);

        [$completedCustomer, , , $completedBooking] = $this->fixture(BookingStatus::Completed, '2026-04-22 09:00:00');

        Sanctum::actingAs($completedCustomer);

        $this->postJson('/api/v1/reviews', [
            'booking_id' => $completedBooking->id,
            'rating' => 4,
            'comment' => 'First review.',
        ])->assertCreated();

        $this->postJson('/api/v1/reviews', [
            'booking_id' => $completedBooking->id,
            'rating' => 5,
            'comment' => 'Second review should fail.',
        ])->assertStatus(422);
    }

    public function test_provider_and_service_pages_show_average_rating_and_reviews(): void
    {
        [$customer, $provider, $service, $booking] = $this->fixture(BookingStatus::Completed);

        Review::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'rating' => 5,
            'comment' => 'Excellent service.',
        ]);

        [$customerTwo, , , $bookingTwo] = $this->fixture(BookingStatus::Completed, '2026-04-27 09:00:00', $provider, $service);

        Review::query()->create([
            'booking_id' => $bookingTwo->id,
            'customer_id' => $customerTwo->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'rating' => 3,
            'comment' => 'Solid but room to improve.',
        ]);

        $this->getJson("/api/v1/providers/{$provider->id}")
            ->assertOk()
            ->assertJsonPath('data.average_rating', 4)
            ->assertJsonPath('data.reviews_count', 2)
            ->assertJsonFragment(['rating' => 3])
            ->assertJsonFragment(['rating' => 5]);

        $this->getJson("/api/v1/catalog/services/{$service->id}")
            ->assertOk()
            ->assertJsonPath('data.average_rating', 4)
            ->assertJsonPath('data.reviews_count', 2)
            ->assertJsonFragment(['comment' => 'Excellent service.'])
            ->assertJsonFragment(['comment' => 'Solid but room to improve.']);
    }

    /**
     * @return array{User, User, Service, Booking}
     */
    private function fixture(
        BookingStatus $status,
        string $startsAt = '2026-04-21 09:00:00',
        ?User $provider = null,
        ?Service $service = null,
    ): array {
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
        ]);

        $provider ??= User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Reviewed Provider',
        ]);

        if (! $provider->providerProfile) {
            ProviderProfile::factory()->create([
                'user_id' => $provider->id,
                'business_name' => 'Reviewed Studio',
                'city' => 'Los Angeles',
            ]);
        }

        $service ??= Service::factory()->create([
            'category_id' => ServiceCategory::factory()->create()->id,
            'name' => 'Therapy Session',
            'duration_minutes' => 60,
            'base_price' => 90,
        ]);

        $provider->services()->syncWithoutDetaching([
            $service->id => ['custom_price' => 95, 'is_active' => true],
        ]);

        $starts = Carbon::parse($startsAt);
        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
            'total_amount' => 95,
            'currency' => 'usd',
            'status' => $status,
        ]);

        Payment::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'gateway' => 'fake',
            'gateway_reference' => 'fake_review_payment_'.$booking->id,
            'amount' => 95,
            'currency' => 'usd',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        return [$customer, $provider->fresh(['providerProfile']), $service, $booking];
    }
}
