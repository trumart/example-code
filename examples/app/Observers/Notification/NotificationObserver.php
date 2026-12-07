<?php

namespace App\Observers\Notification;

use App\Enums\NotificationActionState;
use App\Models\Notification\Notification;
use App\Services\Notification\NotificationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Observer уведомлений.
 *
 * Сознательно НЕ ведёт ActivityLog: уведомления создаются массово
 * (на каждый чих системы), журнал был бы зашумлён бесполезными записями.
 * При необходимости аудита смотри `notifications` напрямую.
 */
class NotificationObserver
{
    public const CACHE_TAG = 'notifications';

    /**
     * Значения, которые выводятся из типа уведомления.
     *
     * Записи создаются тремя путями (NotificationService::create,
     * SendNotificationJob, DatabaseChannel), и два из них про action_state
     * и priority ничего не знали: почти вся прод-лента ложилась без признака
     * «требует действия», из-за чего таб «Требуют действия» оставался пустым,
     * а доменные кнопки не появлялись — supports() отдаёт их только пока
     * action_state = pending. Теперь заполнение живёт в одной точке, через
     * которую проходят все три пути.
     *
     * Явно переданное значение не перетирается: отправитель знает о своём
     * событии больше, чем справочник типов.
     */
    public function creating(Notification $notification): void
    {
        if ($notification->priority === null) {
            $notification->priority = $notification->type->priority()->value;
        }

        if ($notification->action_state === null && $notification->type->requiresAction()) {
            $notification->action_state = NotificationActionState::Pending;
        }
    }

    public function created(Notification $notification): void
    {
        $this->clearUserCache($notification->user_id);
    }

    public function updated(Notification $notification): void
    {
        $this->clearUserCache($notification->user_id);
    }

    public function deleted(Notification $notification): void
    {
        $this->clearUserCache($notification->user_id);
    }

    /**
     * Сбросить кэш ленты адресата — и только его.
     *
     * Раньше здесь сбрасывались теги `notifications` и `users` целиком, то есть
     * весь пользовательский кэш, причём на каждое созданное и на каждое
     * прочитанное уведомление. На проде они создаются пачками (одних только
     * напоминаний о просрочке уходило больше пятисот в сутки), так что общий
     * кэш гасился постоянно, а прочтение чужой карточки выбрасывало ленты всех
     * остальных.
     *
     * Тег `users` не имеет к уведомлениям отношения вовсе: профиль и права
     * человека от того, что ему пришло уведомление, не меняются.
     *
     * Без тегирования в драйвере адресные ключи известны поимённо, поэтому
     * гасятся они, а не весь кэш приложения: общий сброс — несоразмерная
     * цена за одно прочитанное уведомление.
     */
    private function clearUserCache(int $userId): void
    {
        try {
            if (Cache::supportsTags()) {
                Cache::tags([NotificationService::userCacheTag($userId)])->flush();

                return;
            }

            Cache::forget("user.{$userId}.unread_count");
            Cache::forget("user.{$userId}.notification_summary");
        } catch (\Throwable $e) {
            Log::warning('Failed to clear notification cache: '.$e->getMessage());
        }
    }
}
