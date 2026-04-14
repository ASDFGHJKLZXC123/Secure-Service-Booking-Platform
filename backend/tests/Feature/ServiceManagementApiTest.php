<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ServiceManagementApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_browse_available_services_and_open_detail_page(): void
    {
        $category = ServiceCategory::factory()->create([
            'name' => 'Wellness',
            'slug' => 'wellness',
        ]);
        $service = Service::factory()->create([
            'category_id' => $category->id,
            'name' => 'Therapeutic Massage',
            'slug' => 'therapeutic-massage',
        ]);

        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Alex Provider',
        ]);
        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Alex Wellness',
            'city' => 'San Diego',
        ]);
        $provider->services()->sync([
            $service->id => ['custom_price' => 120, 'is_active' => true],
        ]);
        $provider->availability()->createMany([
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
        ]);

        $this->getJson('/api/v1/catalog/services')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Therapeutic Massage']);

        $this->getJson("/api/v1/catalog/services/{$service->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Therapeutic Massage')
            ->assertJsonPath('data.providers.0.profile.business_name', 'Alex Wellness');
    }

    public function test_provider_profile_and_search_filters_return_expected_results(): void
    {
        $category = ServiceCategory::factory()->create();
        $targetService = Service::factory()->create([
            'category_id' => $category->id,
            'name' => 'Premium Facial',
            'slug' => 'premium-facial',
        ]);
        $otherService = Service::factory()->create([
            'category_id' => $category->id,
            'name' => 'Quick Trim',
            'slug' => 'quick-trim',
        ]);

        $provider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Mia Provider',
        ]);
        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Mia Beauty',
            'city' => 'Irvine',
        ]);
        $provider->services()->sync([
            $targetService->id => ['custom_price' => 80, 'is_active' => true],
        ]);
        $provider->availability()->createMany([
            ['day_of_week' => 2, 'start_time' => '10:00', 'end_time' => '18:00', 'is_active' => true],
        ]);

        $otherProvider = User::factory()->create([
            'role' => UserRole::Provider,
            'name' => 'Noah Provider',
        ]);
        ProviderProfile::factory()->create([
            'user_id' => $otherProvider->id,
            'business_name' => 'Noah Cuts',
            'city' => 'Anaheim',
        ]);
        $otherProvider->services()->sync([
            $otherService->id => ['custom_price' => 35, 'is_active' => true],
        ]);

        $this->getJson('/api/v1/catalog/services?search=facial')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Premium Facial'])
            ->assertJsonMissing(['name' => 'Quick Trim']);

        $this->getJson('/api/v1/providers?search=irvine')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Mia Provider'])
            ->assertJsonMissing(['name' => 'Noah Provider']);

        $this->getJson("/api/v1/providers/{$provider->id}")
            ->assertOk()
            ->assertJsonPath('data.profile.business_name', 'Mia Beauty')
            ->assertJsonPath('data.availability.0.day_of_week', 2)
            ->assertJsonPath('data.services.0.name', 'Premium Facial');
    }

    public function test_provider_can_save_profile_offerings_and_availability(): void
    {
        $provider = User::factory()->create([
            'role' => UserRole::Provider,
        ]);
        Sanctum::actingAs($provider);
        $category = ServiceCategory::factory()->create();
        $service = Service::factory()->create([
            'category_id' => $category->id,
        ]);

        $this->putJson('/api/v1/provider/profile', [
                'business_name' => 'Provider Studio',
                'bio' => 'Focused on premium appointments.',
                'experience_years' => 5,
                'city' => 'Los Angeles',
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('provider.profile.business_name', 'Provider Studio');

        $this->putJson('/api/v1/provider/services', [
                'services' => [
                    [
                        'service_id' => $service->id,
                        'custom_price' => 99,
                        'is_active' => true,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('provider.services.0.id', $service->id);

        $this->putJson('/api/v1/provider/availability', [
                'availability' => [
                    [
                        'day_of_week' => 1,
                        'start_time' => '09:00',
                        'end_time' => '17:00',
                        'is_active' => true,
                    ],
                    [
                        'day_of_week' => 4,
                        'start_time' => '10:00',
                        'end_time' => '14:00',
                        'is_active' => true,
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('provider.availability.1.day_of_week', 4);
    }

    public function test_admin_can_manage_service_records_and_non_admin_cannot(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::Admin,
        ]);
        $customer = User::factory()->create([
            'role' => UserRole::Customer,
        ]);

        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/admin/categories', [
                'name' => 'Blocked',
                'slug' => 'blocked',
                'description' => 'Blocked category',
                'is_active' => true,
            ])
            ->assertForbidden();

        Sanctum::actingAs($admin);

        $categoryResponse = $this->postJson('/api/v1/admin/categories', [
                'name' => 'Hair Services',
                'slug' => 'hair-services',
                'description' => 'Hair and styling services',
                'is_active' => true,
            ])
            ->assertCreated();

        $categoryId = $categoryResponse->json('category.id');

        $serviceResponse = $this->postJson('/api/v1/admin/services', [
                'category_id' => $categoryId,
                'name' => 'Luxury Blowout',
                'slug' => 'luxury-blowout',
                'description' => 'Wash, blow dry, and finish.',
                'base_price' => 65,
                'duration_minutes' => 60,
                'is_active' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('service.name', 'Luxury Blowout');

        $serviceId = $serviceResponse->json('service.id');

        $this->patchJson("/api/v1/admin/services/{$serviceId}", [
                'category_id' => $categoryId,
                'name' => 'Luxury Blowout Plus',
                'slug' => 'luxury-blowout-plus',
                'description' => 'Wash, blow dry, and premium finish.',
                'base_price' => 75,
                'duration_minutes' => 75,
                'is_active' => true,
            ])
            ->assertOk()
            ->assertJsonPath('service.name', 'Luxury Blowout Plus');

        $this->deleteJson("/api/v1/admin/services/{$serviceId}")
            ->assertOk();

        $this->assertDatabaseMissing('services', [
            'id' => $serviceId,
        ]);
    }
}
