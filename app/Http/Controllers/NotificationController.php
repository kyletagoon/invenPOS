<?php

namespace App\Http\Controllers;

use App\Services\NotificationFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationFeedService $feed): JsonResponse
    {
        return response()->json($feed->for($request->user()));
    }

    public function seen(Request $request, NotificationFeedService $feed): JsonResponse
    {
        $data = $request->validate([
            'notification_ids' => ['sometimes', 'array', 'max:20'],
            'notification_ids.*' => ['uuid'],
            'request_ids' => ['sometimes', 'array', 'max:20'],
            'request_ids.*' => ['integer', 'min:1'],
        ]);
        $feed->markSeen($request->user(), $data['notification_ids'] ?? ($data ? [] : null), $data['request_ids'] ?? []);

        return response()->json(['success' => true]);
    }
}
