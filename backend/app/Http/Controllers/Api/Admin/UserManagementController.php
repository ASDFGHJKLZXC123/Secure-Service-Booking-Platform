<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserManagementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = User::query()
            ->with(['providerProfile'])
            ->withCount(['customerBookings', 'providerBookings']);

        if ($role = $request->string('role')->toString()) {
            $query->where('role', UserRole::from($role));
        }

        if ($search = $request->string('search')->toString()) {
            $query->where(function ($userQuery) use ($search): void {
                $userQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return AdminUserResource::collection($query->orderBy('name')->get());
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'role' => ['sometimes', 'in:customer,provider,admin'],
            'account_status' => ['sometimes', 'in:active,suspended'],
        ]);

        $user->fill($validated);
        $user->save();

        return response()->json([
            'message' => 'User updated successfully.',
            'user' => new AdminUserResource($user->fresh()->load('providerProfile')->loadCount(['customerBookings', 'providerBookings'])),
        ]);
    }
}
