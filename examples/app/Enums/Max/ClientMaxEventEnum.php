<?php

declare(strict_types=1);

namespace App\Enums\Max;

/**
 * Повод написать клиенту в MAX.
 */
enum ClientMaxEventEnum: string
{
    case OrderAccepted = 'order_accepted';

    case OrderPickupReady = 'order_pickup_ready';

    case BackInStock = 'back_in_stock';

    case ReviewRequest = 'review_request';

    public function label(): string
    {
        return match ($this) {
            self::OrderAccepted => 'Заказ принят',
            self::OrderPickupReady => 'Заказ готов к выдаче',
            self::BackInStock => 'Товар снова в наличии',
            self::ReviewRequest => 'Просьба оценить заказ',
        };
    }
}
