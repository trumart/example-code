<?php

declare(strict_types=1);

namespace App\DTO\Max;

use App\Enums\Max\ClientMaxEventEnum;

/**
 * Готовое к отправке уведомление клиенту в MAX.
 *
 * Собирается источником события (заказ, подписка, просьба об отзыве) и
 * уходит в очередь целиком: отправителю не нужно знать ни заказ, ни товар.
 */
final readonly class ClientMaxNotificationData
{
    /**
     * @param  int|null  $siteId  витрина события — по ней выбирается бот
     * @param  int|null  $customerUserId  учётная запись покупателя витрины — её настройки уведомлений
     * @param  list<MaxKeyboardButtonData>  $buttons
     * @param  string|null  $dedupeKey  одно сообщение на событие («order_accepted:15»)
     */
    public function __construct(
        public int $clientId,
        public ?int $siteId,
        public ?int $customerUserId,
        public ClientMaxEventEnum $event,
        public string $text,
        public array $buttons = [],
        public ?string $dedupeKey = null,
    ) {}
}
