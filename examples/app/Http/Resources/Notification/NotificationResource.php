<?php

namespace App\Http\Resources\Notification;

use App\DTO\Notification\NotificationAction;
use App\DTO\Notification\NotificationTag;
use App\Models\Notification\Notification;
use App\Models\User\User;
use App\Services\Notification\Actions\NotificationActionResolver;
use App\Services\Notification\NotificationTagBuilder;
use App\Services\Notification\NotificationTargetResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Notification\Notification */
class NotificationResource extends JsonResource
{
    /**
     * Получатель, для которого считаются доступные действия.
     *
     * Обычно это авторизованный пользователь запроса. Но тот же ресурс уходит
     * в broadcast (NotificationSent), а там запроса нет и $request->user()
     * пустой — карточка приезжала бы по сокету без единой кнопки. Для таких
     * случаев получатель передаётся явно через forRecipient().
     */
    private ?User $recipient = null;

    public static function forRecipient(Notification $notification, ?User $recipient): self
    {
        $resource = new self($notification);
        $resource->recipient = $recipient;

        return $resource;
    }

    /**
     * Поля добавляются, но не переименовываются и не удаляются: на этом же
     * ресурсе живёт страница /notifications, которую сейчас не трогаем.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Notification $notification */
        $notification = $this->resource;

        $recipient = $this->recipient ?? $request->user();

        $tagBuilder = app(NotificationTagBuilder::class);

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'type' => $this->type->value,
            'type_title' => $this->type->getTitle(),
            'category' => $this->type->category()->value,
            'priority' => $this->priority,
            'title' => $this->title,
            'message' => $this->message,
            'data' => $this->data,
            'notifiable_type' => $this->notifiable_type,
            'notifiable_id' => $this->notifiable_id,
            'read_at' => $this->read_at?->toISOString(),
            'is_read' => $this->isRead(),
            'is_personal' => $this->type->isPersonal(),
            'action_state' => $this->action_state?->value,
            'requires_action' => $this->requiresAction(),
            'snoozed_until' => $this->snoozed_until?->toISOString(),
            'priority_badge' => $tagBuilder->badge($notification),
            'tags' => array_map(
                fn (NotificationTag $tag): array => $tag->toArray(),
                $tagBuilder->build($notification),
            ),
            'highlights' => $tagBuilder->highlights($notification),
            'target' => app(NotificationTargetResolver::class)->resolve($notification)->toArray(),
            'actions' => array_map(
                fn (NotificationAction $action): array => $action->toArray(),
                app(NotificationActionResolver::class)->available($notification, $recipient),
            ),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
        ];
    }
}
