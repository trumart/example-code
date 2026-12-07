<?php

declare(strict_types=1);

namespace App\Services\Max\Notifications;

use App\Enums\Max\ClientMaxDeliveryOutcomeEnum;
use App\Enums\Max\ClientMaxEventEnum;
use App\Models\Order\Order;
use App\Repositories\Order\OrderAcceptedEmailRepository;
use App\Services\Max\MaxApiException;
use App\Services\Max\Notifications\Templates\OrderMaxMessageTemplates;
use Carbon\CarbonInterface;

/**
 * Уведомление о заказе в MAX: заказ перечитывается в момент отправки, клиент
 * ищется по телефону заказа, текст собирает шаблон события
 * ({@see OrderMaxMessageTemplates}). Письма по тем же событиям уходят
 * независимо — MAX дополнительный канал.
 */
class OrderMaxNotificationService
{
    public function __construct(
        private readonly OrderAcceptedEmailRepository $orders,
        private readonly OrderMaxMessageTemplates $templates,
        private readonly MaxClientLocator $clients,
        private readonly ClientMaxNotifier $notifier,
    ) {}

    /** @throws MaxApiException временная ошибка MAX — задачу повторить */
    public function send(int $orderId, ClientMaxEventEnum $event, CarbonInterface $occurredAt): ClientMaxDeliveryOutcomeEnum
    {
        $template = $this->templates->for($event);
        $order = $template === null ? null : $this->orders->findForEmail($orderId);

        if ($template === null || $order === null || ! $template->applies($order) || $order->user_id === Order::systemUserId()) {
            return ClientMaxDeliveryOutcomeEnum::NotApplicable;
        }

        $clientId = $this->clients->clientIdForPhone($order->user_phone);

        // Сначала дешёвая проверка адресата: у большинства клиентов MAX нет, и
        // собирать для них переменные письма незачем.
        if ($clientId === null || ! $this->notifier->canNotify($clientId, $order->site_id, null)) {
            return ClientMaxDeliveryOutcomeEnum::NoContact;
        }

        return $this->notifier->deliver($template->build($order, $clientId, $occurredAt));
    }
}
