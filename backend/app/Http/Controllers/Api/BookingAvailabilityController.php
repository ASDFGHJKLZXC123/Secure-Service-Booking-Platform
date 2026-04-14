<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingAvailabilityService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BookingAvailabilityController extends Controller
{
    public function __construct(private readonly BookingAvailabilityService $availabilityService)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider_id' => ['required', 'exists:users,id'],
            'service_id' => ['required', 'exists:services,id'],
            'date' => ['required', 'date'],
        ]);

        $provider = User::query()->findOrFail($validated['provider_id']);
        $service = Service::query()->findOrFail($validated['service_id']);
        $date = Carbon::parse($validated['date']);

        return response()->json([
            'data' => $this->availabilityService->slotsForDate($service, $provider, $date)->all(),
        ]);
    }
}
