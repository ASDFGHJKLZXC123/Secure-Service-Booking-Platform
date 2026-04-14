<?php

namespace Database\Seeders;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\ProviderBlockedWindow;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'role' => UserRole::Admin,
        ]);

        $customer = User::factory()->create([
            'name' => 'Customer User',
            'email' => 'customer@example.com',
            'role' => UserRole::Customer,
        ]);

        $beauty = ServiceCategory::factory()->create([
            'name' => 'Beauty & Grooming',
            'slug' => 'beauty-grooming',
            'description' => 'Salon, spa, and self-care services.',
        ]);

        $wellness = ServiceCategory::factory()->create([
            'name' => 'Wellness & Therapy',
            'slug' => 'wellness-therapy',
            'description' => 'Massage, wellness, and personal care.',
        ]);

        $haircut = Service::factory()->create([
            'category_id' => $beauty->id,
            'name' => 'Signature Haircut',
            'slug' => 'signature-haircut',
            'description' => 'Consultation, wash, and styled haircut.',
            'base_price' => 45,
            'duration_minutes' => 60,
        ]);

        $massage = Service::factory()->create([
            'category_id' => $wellness->id,
            'name' => 'Deep Tissue Massage',
            'slug' => 'deep-tissue-massage',
            'description' => 'Targeted muscle recovery and stress relief.',
            'base_price' => 95,
            'duration_minutes' => 90,
        ]);

        $provider = User::factory()->create([
            'name' => 'Sophia Provider',
            'email' => 'provider@example.com',
            'role' => UserRole::Provider,
        ]);

        ProviderProfile::factory()->create([
            'user_id' => $provider->id,
            'business_name' => 'Sophia Studio',
            'bio' => 'Independent provider focused on premium personal care appointments.',
            'experience_years' => 7,
            'city' => 'Los Angeles',
            'is_active' => true,
        ]);

        $provider->services()->sync([
            $haircut->id => ['custom_price' => 55, 'is_active' => true],
            $massage->id => ['custom_price' => 110, 'is_active' => true],
        ]);

        $provider->availability()->createMany([
            ['day_of_week' => 1, 'start_time' => '09:00', 'end_time' => '17:00', 'is_active' => true],
            ['day_of_week' => 3, 'start_time' => '10:00', 'end_time' => '18:00', 'is_active' => true],
            ['day_of_week' => 5, 'start_time' => '11:00', 'end_time' => '16:00', 'is_active' => true],
        ]);

        Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $massage->id,
            'starts_at' => now()->addDays(3)->setTime(10, 0),
            'ends_at' => now()->addDays(3)->setTime(11, 30),
            'total_amount' => 110,
            'currency' => config('payment.currency', 'usd'),
            'status' => BookingStatus::Pending,
            'notes' => 'Seeded booking for Stage 4 preview.',
        ]);

        Booking::query()->create([
            'customer_id' => $customer->id,
            'provider_id' => $provider->id,
            'service_id' => $haircut->id,
            'starts_at' => now()->addDays(5)->setTime(11, 0),
            'ends_at' => now()->addDays(5)->setTime(12, 0),
            'total_amount' => 55,
            'currency' => config('payment.currency', 'usd'),
            'status' => BookingStatus::Confirmed,
            'notes' => 'Seeded confirmed booking for Stage 5 provider dashboard.',
        ]);

        ProviderBlockedWindow::query()->create([
            'provider_id' => $provider->id,
            'starts_at' => now()->addDays(4)->setTime(13, 0),
            'ends_at' => now()->addDays(4)->setTime(15, 0),
            'reason' => 'Seeded blocked time for dashboard preview.',
        ]);
    }
}
