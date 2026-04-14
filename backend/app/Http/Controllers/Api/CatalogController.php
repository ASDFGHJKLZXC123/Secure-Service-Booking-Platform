<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServiceCategoryResource;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Models\ServiceCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        $categories = ServiceCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return ServiceCategoryResource::collection($categories);
    }

    public function services(Request $request): AnonymousResourceCollection
    {
        $query = Service::query()
            ->with([
                'category',
                'providers' => fn ($providerQuery) => $providerQuery
                    ->with('providerProfile')
                    ->withCount('providerReviews as reviews_count')
                    ->withAvg('providerReviews as reviews_avg_rating', 'rating'),
            ])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->where('is_active', true)
            ->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('is_active', true));

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($serviceQuery) use ($search): void {
                $serviceQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($categoryId = $request->integer('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($providerId = $request->integer('provider_id')) {
            $query->whereHas('providers', fn ($providerQuery) => $providerQuery->where('users.id', $providerId));
        }

        if ($request->filled('min_price')) {
            $query->where('base_price', '>=', (float) $request->input('min_price'));
        }

        if ($request->filled('max_price')) {
            $query->where('base_price', '<=', (float) $request->input('max_price'));
        }

        return ServiceResource::collection($query->orderBy('name')->get());
    }

    public function showService(Service $service): ServiceResource
    {
        $service->load([
            'category',
            'providers' => fn ($providerQuery) => $providerQuery
                ->with('providerProfile')
                ->withCount('providerReviews as reviews_count')
                ->withAvg('providerReviews as reviews_avg_rating', 'rating'),
            'reviews.customer',
        ])->loadCount('reviews')
            ->loadAvg('reviews', 'rating');

        return new ServiceResource($service);
    }
}
