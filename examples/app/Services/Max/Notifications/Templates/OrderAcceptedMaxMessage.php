<?php

declare(strict_types=1);

namespace App\Services\Max\Notifications\Templates;

use App\Enums\Max\ClientMaxEventEnum;
use App\Models\Order\Order;
use App\Services\Order\OrderAcceptedEmailValues;
use Carbon\CarbonInterface;

/**
 * «Заказ принят»: номер, способ и дата получения, сумма и оплата, кнопка
 * «Открыть заказ» (страница статуса без входа).
 */
class OrderAcceptedMaxMessage extends OrderMaxMessageTemplate
{
    private const REF = 'max_accepted';

    public function __construct(private readonly OrderAcceptedEmailValues $values) {}

    public function event(): ClientMaxEventEnum
    {
        return ClientMaxEventEnum::OrderAccepted;
    }

    public function applies(Order $order): bool
    {
        return $order->seller_id === null;
    }

    protected function values(Order $order, CarbonInterface $occurredAt): array
    {
        return $this->values->build($order, '', self::REF);
    }

    protected function lines(array $values): array
    {
        $isPickup = MaxMessageText::value($values, 'is_pickup') !== '';
        $date = MaxMessageText::value($values, 'delivery_date');
        $slot = MaxMessageText::value($values, 'delivery_slot');
        $isPaid = MaxMessageText::value($values, 'is_paid') !== '';

        return [
            'Заказ №'.MaxMessageText::value($values, 'order_number').' принят — мы уже собираем его.',
            ($isPickup ? 'Самовывоз' : 'Доставка').': '.($date !== '' ? $date.($slot !== '' ? ', '.$slot : '') : 'дату сообщим отдельно'),
            MaxMessageText::value($values, 'delivery_address'),
            'Сумма: '.MaxMessageText::value($values, 'order_total').($isPaid ? ' — оплачено' : ' — оплата при получении'),
            MaxMessageText::value($values, 'items_count'),
        ];
    }

    protected function buttons(array $values): array
    {
        return $this->linkButton('Открыть заказ', MaxMessageText::value($values, 'order_status_url'));
    }
}
