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
        $feed->markSeen($request->user());

        return response()->json(['success' => true]);
    }
}
