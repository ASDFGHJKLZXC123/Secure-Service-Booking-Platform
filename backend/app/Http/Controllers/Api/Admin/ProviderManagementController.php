<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProviderManagementController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $providers = User::query()
            ->where('role', UserRole::Provider)
            ->with(['providerProfile', 'services.category', 'availability'])
            ->withCount('providerReviews as reviews_count')
            ->withAvg('providerReviews as reviews_avg_rating', 'rating')
            ->orderBy('name')
            ->get();

        return ProviderProfileResource::collection($providers);
    }

    public function update(Request $request, User $provider): JsonResponse
    {
        abort_unless($provider->role === UserRole::Provider, 404);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'city' => ['nullable', 'string', 'max:255'],
            'business_name' => ['nullable', 'string', 'max:255'],
        ]);

        $profile = $provider->providerProfile()->firstOrCreate();
        $profile->update([
            'is_active' => $validated['is_active'],
            'city' => $validated['city'] ?? $profile->city,
            'business_name' => $validated['business_name'] ?? $profile->business_name,
        ]);

        return response()->json([
            'message' => 'Provider updated successfully.',
            'provider' => new ProviderProfileResource(
                $provider->fresh()
                    ->load(['providerProfile', 'services.category', 'availability', 'providerReviews.customer'])
                    ->loadCount('providerReviews as reviews_count')
                    ->loadAvg('providerReviews as reviews_avg_rating', 'rating')
            ),
        ]);
    }
}
