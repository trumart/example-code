<?php

namespace App\Jobs\Notification;

use App\Enums\NotificationChannelType;
use App\Enums\NotificationType;
use App\Enums\WorkersPost\PostResponsibilityZone;
use App\Events\NotificationSent;
use App\Models\Notification\Notification;
use App\Models\Notification\UserNotificationChannel;
use App\Services\Notification\ChannelBridge;
use App\Services\PostResponsibility\ResponsibleUsersResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Создать уведомление и разослать его по каналам получателя.
 *
 * Долгое время job'ов отправки было четыре, и этот — самый массовый (36 мест
 * диспатча, около 35 типов) — каналов не знал вовсе: запись в ленту и
 * веб-сокет, дальше ничего. Матрица «тип × канал» при этом честно предлагала
 * настроить push и почту для тех же типов, и настройка не работала. Заметнее
 * всего это было на пуле заказов: NotificationChannelSettingsSeeder назначает
 * WebPush/Fcm/Apn каналами по умолчанию для order_pool_free и order_pool_stale
 * с обоснованием «продавец в зале панель не смотрит», а push по свободным
 * заказам не уходил никогда.
 *
 * Мост ниже отдаёт доставку {@see DeliverNotificationChannelsJob} — он ровно
 * для этого и сделан. Database и Broadcast исключены: запись уже создана, а
 * NotificationSent уже отправлен здесь же, и повтор дал бы в браузере второе
 * всплытие того же уведомления.
 *
 * Мост выключен по умолчанию (`notifications.channel_bridge.enabled`): личный
 * канал WebPush включён у части сотрудников и действует на ВСЕ типы, так что
 * разовое включение превратило бы каждое уведомление ленты в push на телефон.
 * Пока флаг снят, job ведёт себя ровно как прежде — лента и веб-сокет.
 *
 * Уведомление по зоне ответственности (`zone`) дополнительно уходит в каналы,
 * выбранные для зоны в карточке должности получателя, — независимо от моста:
 * эти каналы администратор назначил явно.
 */
class SendNotificationJob implements ShouldQueue
{
    use Queueable;

    /** @var array<int, string> */
    private static array $reportedSkippedTypes = [];

    public function __construct(
        private int $userId,
        private NotificationType $type,
        private string $message,
        private ?string $title = null,
        private array $data = [],
        private ?Model $notifiable = null,
        private ?PostResponsibilityZone $zone = null,
    ) {
        $this->onQueue('notifications');

        // $notifiable сериализуется через SerializesModels. Уведомления по автозадачам
        // диспатчатся внутри транзакции создания задачи, и воркер успевал забрать job
        // раньше коммита — job падал с ModelNotFoundException на существующую задачу.
        $this->afterCommit = true;
    }

    public function handle(): void
    {
        // Личная настройка сотрудника (матрица #1070): выключенный database —
        // нет записи в ленте, а значит нечего ни рассылать, ни показывать;
        // выключенный broadcast — запись есть, но всплытия в браузере нет.
        $isDatabaseOff = $this->isChannelDisabledByUser(NotificationChannelType::Database);
        $isBroadcastOff = $this->isChannelDisabledByUser(NotificationChannelType::Broadcast);

        if ($isDatabaseOff) {
            return;
        }

        $notification = Notification::create([
            'user_id' => $this->userId,
            'type' => $this->type->value,
            'title' => $this->title ?? $this->type->getTitle(),
            'message' => $this->message,
            'data' => $this->data,
            'notifiable_id' => $this->notifiable?->id,
            'notifiable_type' => $this->notifiable
                ? (array_flip(Relation::morphMap())[get_class($this->notifiable)] ?? get_class($this->notifiable))
                : null,
        ]);

        if (! $isBroadcastOff) {
            broadcast(new NotificationSent($notification))->toOthers();
        }

        $zoneChannels = $this->zone !== null
            ? array_map(
                static fn (NotificationChannelType $channel): string => $channel->value,
                app(ResponsibleUsersResolver::class)->deliveryChannels($this->zone, $this->userId),
            )
            : [];

        if ($zoneChannels !== []) {
            DeliverNotificationChannelsJob::dispatch($notification->id, [], $zoneChannels);
        }

        $skipReason = ChannelBridge::dispatch($notification, $this->type, [
            NotificationChannelType::Database->value,
            NotificationChannelType::Broadcast->value,
            ...$zoneChannels,
        ]);

        if ($skipReason !== null) {
            $this->reportBridgeSkipped($skipReason);
        }
    }

    /**
     * Выключил ли получатель канал в личных настройках (is_enabled=false).
     * Нет строки настройки — канал не выключен.
     */
    private function isChannelDisabledByUser(NotificationChannelType $channelType): bool
    {
        return UserNotificationChannel::query()
            ->forUser($this->userId)
            ->ofType($channelType)
            ->where('is_enabled', false)
            ->exists();
    }

    /**
     * Записать в лог пропуск внешних каналов — раз на тип за процесс.
     */
    private function reportBridgeSkipped(string $reason): void
    {
        if (in_array($this->type->value, self::$reportedSkippedTypes, true)) {
            return;
        }

        self::$reportedSkippedTypes[] = $this->type->value;

        Log::channel('notifications')->info('Мост каналов пропущен: внешние каналы матрицы не отправляются', [
            'type' => $this->type->value,
            'reason' => $reason,
        ]);
    }

    /**
     * Сбросить память о залогированных типах (для тестов долгоживущего процесса).
     */
    public static function resetReportedSkippedTypes(): void
    {
        self::$reportedSkippedTypes = [];
    }
}
