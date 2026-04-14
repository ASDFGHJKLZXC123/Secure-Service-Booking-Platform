<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreServiceRequest;
use App\Http\Requests\Admin\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServiceController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ServiceResource::collection(
            Service::query()->with(['category', 'providers.providerProfile'])->orderBy('name')->get()
        );
    }

    public function store(StoreServiceRequest $request): JsonResponse
    {
        $service = Service::query()->create($request->validated());
        $service->load(['category', 'providers.providerProfile']);

        return response()->json([
            'message' => 'Service created successfully.',
            'service' => new ServiceResource($service),
        ], 201);
    }

    public function update(UpdateServiceRequest $request, Service $service): JsonResponse
    {
        $service->update($request->validated());
        $service->load(['category', 'providers.providerProfile']);

        return response()->json([
            'message' => 'Service updated successfully.',
            'service' => new ServiceResource($service->fresh()->load(['category', 'providers.providerProfile'])),
        ]);
    }

    public function destroy(Service $service): JsonResponse
    {
        $service->delete();

        return response()->json([
            'message' => 'Service deleted successfully.',
        ]);
    }
}
