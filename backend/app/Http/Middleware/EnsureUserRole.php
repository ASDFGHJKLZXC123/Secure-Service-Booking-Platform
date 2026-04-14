<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return new JsonResponse(['message' => 'Unauthenticated.'], 401);
        }

        $allowedRoles = collect($roles)
            ->map(static fn (string $role): string => UserRole::from($role)->value)
            ->all();

        $currentRole = $user->role instanceof UserRole
            ? $user->role->value
            : (string) $user->getAttribute('role');

        if (! in_array($currentRole, $allowedRoles, true)) {
            return new JsonResponse(['message' => 'This action is unauthorized.'], 403);
        }

        return $next($request);
    }
}
