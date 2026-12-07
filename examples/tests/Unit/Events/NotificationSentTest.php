<?php

namespace Tests\Unit\Events;

use App\Enums\NotificationType;
use App\Events\NotificationSent;
use App\Models\Notification\Notification;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Tests\TestCase;

class NotificationSentTest extends TestCase
{
    public function test_implements_should_broadcast(): void
    {
        $notification = $this->createNotification();
        $event = new NotificationSent($notification);

        $this->assertInstanceOf(ShouldBroadcast::class, $event);
    }

    /**
     * Канал приватный: полезная нагрузка несёт data уведомления, и на публичном
     * канале её мог бы прочитать любой подписчик «user.{чужой id}».
     */
    public function test_broadcast_on_returns_private_user_channel(): void
    {
        $notification = $this->createNotification(['user_id' => 15]);
        $event = new NotificationSent($notification);

        $channel = $event->broadcastOn();

        $this->assertInstanceOf(PrivateChannel::class, $channel);
        $this->assertSame('private-user.15', $channel->name);
    }

    public function test_broadcast_as_returns_correct_name(): void
    {
        $notification = $this->createNotification();
        $event = new NotificationSent($notification);

        $this->assertSame('notification.sent', $event->broadcastAs());
    }

    public function test_broadcast_with_contains_notification_data(): void
    {
        $notification = $this->createNotification([
            'user_id' => 5,
            'type' => NotificationType::OrderCreated,
            'title' => 'Test title',
            'message' => 'Test message',
        ]);
        $event = new NotificationSent($notification);

        $data = $event->broadcastWith();

        $this->assertSame('order_created', $data['type']);
        $this->assertSame('Test title', $data['title']);
        $this->assertSame('Test message', $data['message']);
        $this->assertArrayHasKey('created_at', $data);
    }

    private function createNotification(array $attributes = []): Notification
    {
        $notification = new Notification;
        $notification->forceFill(array_merge([
            'id' => 1,
            'user_id' => 1,
            'type' => NotificationType::SystemAlert,
            'title' => 'Title',
            'message' => 'Message',
            'data' => null,
            'notifiable_type' => null,
            'notifiable_id' => null,
            'read_at' => null,
            'created_at' => now(),
            // Ресурс отдаёт обе отметки времени: без updated_at broadcastWith падает.
            'updated_at' => now(),
        ], $attributes));

        return $notification;
    }
}
