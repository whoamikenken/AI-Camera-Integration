<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['data' => [], 'unread_count' => 0]);
        }

        $baseQuery = DB::table('notifications')
            ->where('notifiable_type', get_class($user))
            ->where('notifiable_id', $user->id);

        $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();

        if ($request->query('filter') === 'unread') {
            $baseQuery->whereNull('read_at');
        }

        $rows = $baseQuery
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        $notifications = $rows->map(function ($row) {
            $decoded = is_string($row->data) ? json_decode($row->data, true) : (array) $row->data;
            if (! is_array($decoded)) {
                $decoded = [];
            }

            return [
                'id' => $row->id,
                'type' => $row->type,
                'title' => $decoded['title'] ?? 'System Notification',
                'message' => $decoded['message'] ?? '',
                'level' => $decoded['level'] ?? 'info',
                'category' => $decoded['category'] ?? 'system',
                'action_url' => $decoded['action_url'] ?? null,
                'meta' => $decoded['meta'] ?? [],
                'data' => $decoded,
                'read_at' => $row->read_at,
                'created_at' => $row->created_at,
            ];
        })->values();

        return response()->json([
            'data' => $notifications,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $updated = DB::table('notifications')
            ->where('id', $id)
            ->where('notifiable_type', get_class($user))
            ->where('notifiable_id', $user->id)
            ->update(['read_at' => now(), 'updated_at' => now()]);

        if (! $updated) {
            return response()->json(['message' => 'Notification not found or access denied.'], 404);
        }

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user) {
            DB::table('notifications')
                ->where('notifiable_type', get_class($user))
                ->where('notifiable_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['message' => 'All notifications marked as read.']);
    }
}
