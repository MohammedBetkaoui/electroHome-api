<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\AdminNotificationRead;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $limit = (int) ($validated['limit'] ?? 30);
        $userId = (int) $request->user()->id;

        $notifications = AdminNotification::query()
            ->leftJoin('admin_notification_reads as reads', function ($join) use ($userId): void {
                $join
                    ->on('reads.admin_notification_id', '=', 'admin_notifications.id')
                    ->where('reads.user_id', '=', $userId);
            })
            ->select([
                'admin_notifications.id',
                'admin_notifications.title',
                'admin_notifications.message',
                'admin_notifications.type',
                'admin_notifications.payload',
                'admin_notifications.created_at',
                DB::raw('CASE WHEN reads.read_at IS NULL THEN 0 ELSE 1 END as is_read'),
            ])
            ->orderByDesc('admin_notifications.created_at')
            ->limit($limit)
            ->get()
            ->map(fn ($item) => [
                'id' => (int) $item->id,
                'title' => $item->title,
                'message' => $item->message,
                'type' => $item->type,
                'payload' => $item->payload,
                'date' => $item->created_at?->toIso8601String(),
                'read' => (bool) $item->is_read,
            ])
            ->values();

        $unreadCount = AdminNotification::query()
            ->leftJoin('admin_notification_reads as reads', function ($join) use ($userId): void {
                $join
                    ->on('reads.admin_notification_id', '=', 'admin_notifications.id')
                    ->where('reads.user_id', '=', $userId);
            })
            ->whereNull('reads.read_at')
            ->count();

        return response()->json([
            'status' => 'success',
            'data' => $notifications,
            'meta' => [
                'serverTime' => now()->toIso8601String(),
                'unreadCount' => $unreadCount,
            ],
        ]);
    }

    public function markRead(Request $request, AdminNotification $notification): JsonResponse
    {
        AdminNotificationRead::query()->updateOrCreate(
            [
                'admin_notification_id' => $notification->id,
                'user_id' => $request->user()->id,
            ],
            [
                'read_at' => now(),
            ]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Notification marquee comme lue.',
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $notificationIds = AdminNotification::query()->pluck('id');

        if ($notificationIds->isEmpty()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Aucune notification a marquer.',
            ]);
        }

        $rows = $notificationIds
            ->map(fn (int $notificationId) => [
                'admin_notification_id' => $notificationId,
                'user_id' => $userId,
                'read_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ])
            ->all();

        DB::table('admin_notification_reads')->upsert(
            $rows,
            ['admin_notification_id', 'user_id'],
            ['read_at', 'updated_at']
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Toutes les notifications ont ete marquees comme lues.',
        ]);
    }

    public function destroy(AdminNotification $notification): JsonResponse
    {
        $notification->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Notification supprimee.',
        ]);
    }

    public function destroyAll(): JsonResponse
    {
        AdminNotification::query()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Toutes les notifications ont ete supprimees.',
        ]);
    }
}
