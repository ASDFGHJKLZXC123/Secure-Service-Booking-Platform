<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProviderProfileResource;
use App\Http\Resources\ProviderSummaryResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Request;

class ProviderDirectoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()
            ->where('role', UserRole::Provider)
            ->with(['providerProfile', 'services.category'])
            ->withCount('providerReviews as reviews_count')
            ->withAvg('providerReviews as reviews_avg_rating', 'rating');

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($providerQuery) use ($search): void {
                $providerQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhereHas('providerProfile', function ($profileQuery) use ($search): void {
                        $profileQuery
                            ->where('business_name', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%");
                    });
            });
        }

        if ($serviceId = $request->integer('service_id')) {
            $query->whereHas('services', fn ($serviceQuery) => $serviceQuery->where('services.id', $serviceId));
        }

        return ProviderSummaryResource::collection($query->orderBy('name')->get());
    }

    public function show(User $provider): ProviderProfileResource
    {
        abort_unless($provider->role === UserRole::Provider, 404);

        $provider->load([
            'providerProfile',
            'services.category',
            'availability',
            'providerReviews.customer',
        ])->loadCount('providerReviews as reviews_count')
            ->loadAvg('providerReviews as reviews_avg_rating', 'rating');

        return new ProviderProfileResource($provider);
    }
}
