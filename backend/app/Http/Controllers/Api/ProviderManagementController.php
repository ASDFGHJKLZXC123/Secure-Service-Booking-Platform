<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\StoreBlockedWindowRequest;
use App\Http\Requests\Provider\SyncProviderServicesRequest;
use App\Http\Requests\Provider\UpdateAvailabilityRequest;
use App\Http\Requests\Provider\UpsertProviderProfileRequest;
use App\Http\Resources\ProviderProfileResource;
use App\Http\Resources\ProviderBlockedWindowResource;
use App\Models\ProviderBlockedWindow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderManagementController extends Controller
{
    public function show(Request $request): ProviderProfileResource
    {
        $provider = $request->user()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows']);

        return new ProviderProfileResource($provider);
    }

    public function upsertProfile(UpsertProviderProfileRequest $request): JsonResponse
    {
        $provider = $request->user();

        $provider->providerProfile()->updateOrCreate(
            ['user_id' => $provider->id],
            $request->validated(),
        );

        return response()->json([
            'message' => 'Provider profile saved successfully.',
            'provider' => new ProviderProfileResource(
                $provider->fresh()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows'])
            ),
        ]);
    }

    public function syncServices(SyncProviderServicesRequest $request): JsonResponse
    {
        $syncData = collect($request->validated('services'))
            ->mapWithKeys(static fn (array $service): array => [
                $service['service_id'] => [
                    'custom_price' => $service['custom_price'],
                    'is_active' => $service['is_active'],
                ],
            ])
            ->all();

        $provider = $request->user();
        $provider->services()->sync($syncData);

        return response()->json([
            'message' => 'Provider service offerings updated successfully.',
            'provider' => new ProviderProfileResource(
                $provider->fresh()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows'])
            ),
        ]);
    }

    public function updateAvailability(UpdateAvailabilityRequest $request): JsonResponse
    {
        $provider = $request->user();
        $provider->availability()->delete();

        $provider->availability()->createMany($request->validated('availability'));

        return response()->json([
            'message' => 'Provider availability saved successfully.',
            'provider' => new ProviderProfileResource(
                $provider->fresh()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows'])
            ),
        ]);
    }

    public function storeBlockedWindow(StoreBlockedWindowRequest $request): JsonResponse
    {
        $blockedWindow = $request->user()->blockedWindows()->create($request->validated());

        return response()->json([
            'message' => 'Blocked time saved successfully.',
            'blocked_window' => new ProviderBlockedWindowResource($blockedWindow),
            'provider' => new ProviderProfileResource(
                $request->user()->fresh()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows'])
            ),
        ], 201);
    }

    public function destroyBlockedWindow(Request $request, ProviderBlockedWindow $blockedWindow): JsonResponse
    {
        abort_unless($blockedWindow->provider_id === $request->user()->id, 404);

        $blockedWindow->delete();

        return response()->json([
            'message' => 'Blocked time removed successfully.',
            'provider' => new ProviderProfileResource(
                $request->user()->fresh()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows'])
            ),
        ]);
    }
}
