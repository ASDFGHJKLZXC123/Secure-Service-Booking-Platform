<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\FlaggedIssueResource;
use App\Models\FlaggedIssue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class FlaggedIssueController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $issues = FlaggedIssue::query()
            ->with(['issueable', 'reporter'])
            ->latest()
            ->get();

        return FlaggedIssueResource::collection($issues);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'issueable_type' => ['required', 'in:booking,payment,review'],
            'issueable_id' => ['required', 'integer'],
            'category' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:2000'],
        ]);

        $map = [
            'booking' => \App\Models\Booking::class,
            'payment' => \App\Models\Payment::class,
            'review' => \App\Models\Review::class,
        ];

        $issueableClass = $map[$validated['issueable_type']];
        $issueable = $issueableClass::query()->findOrFail($validated['issueable_id']);

        $issue = FlaggedIssue::query()->create([
            'reporter_id' => $request->user()->id,
            'issueable_type' => $issueable::class,
            'issueable_id' => $issueable->getKey(),
            'category' => $validated['category'],
            'description' => $validated['description'],
            'status' => 'open',
        ]);

        return response()->json([
            'message' => 'Issue flagged successfully.',
            'issue' => new FlaggedIssueResource($issue->load(['issueable', 'reporter'])),
        ], 201);
    }

    public function update(Request $request, FlaggedIssue $issue): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:open,resolved,dismissed'],
        ]);

        $issue->update([
            'status' => $validated['status'],
            'resolved_at' => $validated['status'] === 'resolved' ? now() : null,
        ]);

        return response()->json([
            'message' => 'Flagged issue updated successfully.',
            'issue' => new FlaggedIssueResource($issue->fresh()->load(['issueable', 'reporter'])),
        ]);
    }
}
