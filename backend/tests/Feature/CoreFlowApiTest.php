<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoreFlowApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-04-20 09:00:00'));
        config()->set('payment.driver', 'fake');
        config()->set('payment.currency', 'usd');
        config()->set('notifications.mail_enabled', false);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_core_flows_work_end_to_end_for_register_login_browse_book_pay_and_manage_booking(): void
    {
        [$provider, $service] = $this->providerFixture();

        $registerResponse = $this->postJson('/api/v1/auth/register', [
            'name' => '  Stage Ten Customer  ',
            'email' => '  STAGE10@EXAMPLE.COM ',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => UserRole::Customer->value,
        ])->assertCreated();

        $customerToken = $registerResponse->json('token');
        $customerId = $registerResponse->json('user.id');

        // Simulate email verification so the customer can access protected routes.
        User::findOrFail($customerId)->markEmailAsVerified();

        $this->postJson('/api/v1/auth/login', [
            'email' => ' stage10@example.com ',
            'password' => 'password',
            'device_name' => 'stage10-device',
        ])
            ->assertOk()
            ->assertJsonPath('user.id', $customerId);

        $this->getJson('/api/v1/catalog/services')
            ->assertOk()
            ->assertJsonFragment(['name' => $service->name]);

        $this->getJson("/api/v1/providers/{$provider->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.business_name', 'Stage Ten Studio');

        $slotsResponse = $this->getJson("/api/v1/booking-slots?provider_id={$provider->id}&service_id={$service->id}&date=2026-04-27")
            ->assertOk();

        $slot = $slotsResponse->json('data.0.starts_at');

        $bookingResponse = $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/v1/bookings', [
                'provider_id' => $provider->id,
                'service_id' => $service->id,
                'starts_at' => $slot,
                'notes' => '  Need a quiet room please.  ',
            ])
            ->assertCreated()
            ->assertJsonPath('booking.status', BookingStatus::Pending->value);

        $bookingId = $bookingResponse->json('booking.id');

        $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson("/api/v1/payments/bookings/{$bookingId}/attempt", [
                'payment_method_token' => 'pm_success',
            ])
            ->assertCreated()
            ->assertJsonPath('booking.status', BookingStatus::Confirmed->value);

        Sanctum::actingAs($provider);

        $this->patchJson("/api/v1/provider/bookings/{$bookingId}/status", [
            'status' => BookingStatus::Completed->value,
        ])
            ->assertOk()
            ->assertJsonPath('booking.status', BookingStatus::Completed->value);

        Sanctum::actingAs(User::findOrFail($customerId));

        $this->getJson("/api/v1/bookings/{$bookingId}")
            ->assertOk()
            ->assertJsonPath('data.status', BookingStatus::Completed->value)
            ->assertJsonPath('data.notes', 'Need a quiet room please.');
    }

    public function test_validation_and_security_guards_handle_bad_input_and_restricted_access(): void
    {
        [$provider, $service] = $this->providerFixture();
        $customer = User::factory()->create(['role' => UserRole::Customer]);

        $customerToken = $customer->createToken('stage10-customer')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->postJson('/api/v1/bookings', [
                'provider_id' => $provider->id,
                'service_id' => $service->id,
                'starts_at' => 'not-a-date',
            ])->assertStatus(422);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();

        $this->withHeader('Authorization', "Bearer {$customerToken}")
            ->getJson('/api/v1/admin/dashboard')
            ->assertForbidden();
    }

    /**
     * @return array{User, Service}
     */
    private function providerFixture(): array
    {
        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Stage Ten Provider',
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Stage Ten Studio',
            'city' => 'Los Angeles',
            'is_active' => true,
        ]);

        $service = Service::factory()->create([
            'category_id' => ServiceCategory::factory()->create()->id,
            'name' => 'Stage Ten Massage',
            'duration_minutes' => 60,
            'base_price' => 120,
            'is_active' => true,
        ]);

        $provider->services()->sync([
            $service->id => ['custom_price' => 135, 'is_active' => true],
        ]);

        $provider->availability()->create([
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '17:00',
            'is_active' => true,
        ]);

        return [$provider, $service];
    }
}
