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
            'all' => ['sometimes', 'boolean'],
            'notification_ids' => ['sometimes', 'array', 'max:20'],
            'notification_ids.*' => ['uuid'],
            'request_ids' => ['sometimes', 'array', 'max:20'],
            'request_ids.*' => ['integer', 'min:1'],
            'dynamic_reads' => ['sometimes', 'array', 'max:20'],
            'dynamic_reads.*.unique_id' => ['required', 'string', 'regex:/\A(?:low|req|expense)_\d+\z/'],
            'dynamic_reads.*.version' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
        ]);
        if ($data['all'] ?? false) {
            $feed->markAllRead($request->user());
        } else {
            $feed->markSeen(
                $request->user(), $data['notification_ids'] ?? ($data ? [] : null),
                $data['request_ids'] ?? [], $data['dynamic_reads'] ?? []
            );
        }

        return response()->json(['success' => true]);
    }
}

