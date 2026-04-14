<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Provider\UploadProviderImageRequest;
use App\Http\Resources\ProviderProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProviderImageController extends Controller
{
    public function update(UploadProviderImageRequest $request): JsonResponse
    {
        $provider = $request->user();
        $profile = $provider->providerProfile;

        abort_unless($profile !== null, 422, 'Provider profile must be created before uploading an image.');

        if ($profile->profile_image_path) {
            Storage::disk('public')->delete($profile->profile_image_path);
        }

        $file = $request->file('image');
        $path = $file->storeAs(
            'provider-images/'.$provider->id,
            Str::uuid().'.'.$file->getClientOriginalExtension(),
            'public',
        );

        $profile->profile_image_path = $path;
        $profile->save();

        return response()->json([
            'message' => 'Provider image updated successfully.',
            'provider' => new ProviderProfileResource(
                $provider->fresh()->load(['providerProfile', 'services.category', 'availability', 'blockedWindows'])
            ),
        ]);
    }
}
