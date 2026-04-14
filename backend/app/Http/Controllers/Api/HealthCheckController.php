<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HealthCheckController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name'),
            'status' => 'ok',
            'timestamp' => now()->toIso8601String(),
            'roles' => array_map(
                static fn (UserRole $role): string => $role->value,
                UserRole::cases(),
            ),
        ]);
    }
}
