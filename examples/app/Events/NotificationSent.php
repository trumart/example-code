<?php

namespace App\Events;

use App\Events\Concerns\SurvivesBroadcastRestart;
use App\Http\Resources\Notification\NotificationResource;
use App\Models\Notification\Notification;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels, SurvivesBroadcastRestart;

    public string $broadcastQueue = 'broadcasts';

    public function __construct(
        public Notification $notification
    ) {}

    /**
     * Канал приватный: полезная нагрузка — это весь NotificationResource,
     * вместе с data (номера заказов, суммы, имена клиентов, тексты
     * комментариев). На публичном канале его мог бы читать кто угодно,
     * подписавшись на «user.{чужой id}» — Reverb публичные каналы не
     * авторизует. Все остальные адресные события панели (звонки, календарь,
     * мессенджер) уже приватные, а колбэк «user.{userId}» в routes/channels.php
     * пускает только владельца.
     */
    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('user.'.$this->notification->user_id);
    }

    public function broadcastAs(): string
    {
        return 'notification.sent';
    }

    /**
     * Полезная нагрузка совпадает с NotificationResource намеренно.
     *
     * Раньше здесь был свой урезанный набор полей, и пришедшее по сокету
     * уведомление отличалось от того же уведомления, загруженного через API:
     * у него не было ни категории, ни цели перехода, поэтому свежая карточка в
     * открытой ленте оказывалась некликабельной до перезагрузки списка.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        // Получатель передаётся явно: в очереди broadcast-задания нет
        // авторизованного запроса, и без него набор действий уехал бы пустым.
        return NotificationResource::forRecipient($this->notification, $this->notification->user)
            ->toArray(request());
    }
}
