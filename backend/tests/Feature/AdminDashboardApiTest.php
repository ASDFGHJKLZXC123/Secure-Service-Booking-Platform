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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDashboardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_system_summary_and_reports_and_manage_entities(): void
    {
        [$admin, $customer, $provider, $service, $booking, $payment, $review] = $this->fixture();

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('summary.total_users', 3)
            ->assertJsonPath('summary.providers', 1)
            ->assertJsonPath('summary.active_services', 1)
            ->assertJsonPath('summary.bookings_total', 1)
            ->assertJsonPath('summary.payments_total', 110);

        $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonFragment(['email' => $customer->email])
            ->assertJsonFragment(['email' => $provider->email]);

        $this->patchJson("/api/v1/admin/users/{$customer->id}", [
            'name' => 'Updated Customer',
        ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Updated Customer');

        $this->getJson('/api/v1/admin/providers')
            ->assertOk()
            ->assertJsonPath('data.0.profile.business_name', 'Managed Studio');

        $this->patchJson("/api/v1/admin/providers/{$provider->id}", [
            'is_active' => false,
            'city' => 'San Francisco',
        ])
            ->assertOk()
            ->assertJsonPath('provider.profile.is_active', false)
            ->assertJsonPath('provider.profile.city', 'San Francisco');

        $this->getJson('/api/v1/admin/reports/bookings')
            ->assertOk()
            ->assertJsonPath('data.0.id', $booking->id)
            ->assertJsonPath('data.0.payment_status', PaymentStatus::Succeeded->value)
            ->assertJsonPath('data.0.review_rating', 4);

        $this->getJson('/api/v1/admin/reports/payments')
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.service_name', $service->name);

        $issueResponse = $this->postJson('/api/v1/admin/issues', [
            'issueable_type' => 'review',
            'issueable_id' => $review->id,
            'category' => 'quality',
            'description' => 'Customer requested manual review.',
        ])
            ->assertCreated()
            ->assertJsonPath('issue.status', 'open');

        $issueId = $issueResponse->json('issue.id');

        $this->getJson('/api/v1/admin/issues')
            ->assertOk()
            ->assertJsonPath('data.0.id', $issueId);

        $this->patchJson("/api/v1/admin/issues/{$issueId}", [
            'status' => 'resolved',
        ])
            ->assertOk()
            ->assertJsonPath('issue.status', 'resolved');
    }

    public function test_admin_permissions_are_protected(): void
    {
        [$admin, $customer] = $this->fixture();

        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/users')->assertForbidden();
        $this->getJson('/api/v1/admin/reports/bookings')->assertForbidden();
        $this->getJson('/api/v1/admin/issues')->assertForbidden();

        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/dashboard')->assertOk();
    }

    /**
     * @return array{User, User, User, Service, Booking, Payment, Review}
     */
    private function fixture(): array
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
            'email' => 'admin-stage9@example.com',
        ]);
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
            'email' => 'customer-stage9@example.com',
        ]);
        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'email' => 'provider-stage9@example.com',
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Managed Studio',
            'city' => 'Los Angeles',
            'is_active' => true,
        ]);

        $service = Service::factory()->create([
            'category_id' => ServiceCategory::factory()->create()->id,
            'name' => 'Admin Report Massage',
            'base_price' => 110,
            'is_active' => true,
        ]);

        $booking = Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'total_amount' => 110,
            'currency' => 'usd',
            'status' => BookingStatus::Completed,
        ]);

        $payment = Payment::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'gateway' => 'fake',
            'gateway_reference' => 'stage9_payment',
            'amount' => 110,
            'currency' => 'usd',
            'status' => PaymentStatus::Succeeded,
            'paid_at' => now(),
        ]);

        $review = Review::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'rating' => 4,
            'comment' => 'Well managed appointment.',
        ]);

        return [$admin, $customer, $provider, $service, $booking, $payment, $review];
    }
}
