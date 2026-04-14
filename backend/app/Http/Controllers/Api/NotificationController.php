<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->limit(25)
            ->get();

        return NotificationResource::collection($notifications);
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        /** @var DatabaseNotification|null $record */
        $record = $request->user()
            ->notifications()
            ->whereKey($notification)
            ->first();

        abort_unless($record, 404);

        if (! $record->read_at) {
            $record->markAsRead();
        }

        return response()->json([
            'message' => 'Notification marked as read.',
            'notification' => new NotificationResource($record->fresh()),
        ]);
    }
}
