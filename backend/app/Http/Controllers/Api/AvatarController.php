<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UploadAvatarRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AvatarController extends Controller
{
    public function update(UploadAvatarRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }

        $file = $request->file('avatar');
        $path = $file->storeAs(
            'avatars/'.$user->id,
            Str::uuid().'.'.$file->getClientOriginalExtension(),
            'public',
        );

        $user->avatar_path = $path;
        $user->save();

        return response()->json([
            'message' => 'Avatar updated successfully.',
            'user' => new UserResource($user->fresh()),
        ]);
    }
}
