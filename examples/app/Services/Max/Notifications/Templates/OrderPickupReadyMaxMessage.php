<?php

declare(strict_types=1);

namespace App\Services\Max\Notifications\Templates;

use App\Enums\Max\ClientMaxEventEnum;
use App\Models\Order\Order;
use App\Services\Order\OrderPickupReadyEmailValues;
use Carbon\CarbonInterface;

/**
 * «Заказ готов к выдаче»: пункт выдачи, режим работы, срок хранения, сумма
 * к оплате; кнопки «Открыть заказ» и «Маршрут».
 */
class OrderPickupReadyMaxMessage extends OrderMaxMessageTemplate
{
    public function __construct(private readonly OrderPickupReadyEmailValues $values) {}

    public function event(): ClientMaxEventEnum
    {
        return ClientMaxEventEnum::OrderPickupReady;
    }

    public function applies(Order $order): bool
    {
        return $order->seller_id === null && $order->status === Order::STATUS_RECEIVED && ! $order->has_delivery;
    }

    protected function values(Order $order, CarbonInterface $occurredAt): array
    {
        return $this->values->build($order, '', $occurredAt);
    }

    protected function lines(array $values): array
    {
        $point = implode(', ', array_filter([MaxMessageText::value($values, 'point_name'), MaxMessageText::value($values, 'point_address')]));
        $hours = MaxMessageText::value($values, 'point_hours');
        $isPaid = MaxMessageText::value($values, 'is_paid') !== '';

        return [
            'Заказ №'.MaxMessageText::value($values, 'order_number').' готов к выдаче!',
            $point !== '' ? 'Где забрать: '.$point : '',
            $hours !== '' ? 'Режим работы: '.$hours : '',
            'Хранится до '.MaxMessageText::value($values, 'storage_until').' ('.MaxMessageText::value($values, 'storage_days').')',
            $isPaid ? 'Заказ оплачен.' : 'К оплате при получении: '.MaxMessageText::value($values, 'to_pay'),
        ];
    }

    protected function buttons(array $values): array
    {
        return [
            ...$this->linkButton('Открыть заказ', MaxMessageText::value($values, 'order_url')),
            ...$this->linkButton('Маршрут', MaxMessageText::value($values, 'route_url')),
        ];
    }
}
