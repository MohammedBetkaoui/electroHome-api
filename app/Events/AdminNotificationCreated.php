<?php

namespace App\Events;

use App\Models\AdminNotification;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminNotificationCreated implements ShouldBroadcastNow
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly AdminNotification $notification
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('admin.notifications')];
    }

    public function broadcastAs(): string
    {
        return 'admin.notification.created';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => (int) $this->notification->id,
            'title' => $this->notification->title,
            'message' => $this->notification->message,
            'type' => $this->notification->type,
            'date' => $this->notification->created_at?->toIso8601String(),
            'payload' => $this->notification->payload,
            'read' => false,
        ];
    }
}
