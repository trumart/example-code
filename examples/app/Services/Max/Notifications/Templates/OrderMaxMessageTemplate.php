<?php

declare(strict_types=1);

namespace App\Services\Max\Notifications\Templates;

use App\DTO\Max\ClientMaxNotificationData;
use App\DTO\Max\MaxKeyboardButtonData;
use App\Enums\Max\ClientMaxEventEnum;
use App\Helpers\StorefrontSites;
use App\Models\Order\Order;
use App\Support\Mail\EmailTemplateRenderer;
use Carbon\CarbonInterface;

/**
 * Шаблон уведомления MAX о заказе (Template Method).
 *
 * Общий скелет — {@see self::build()}: переменные письма того же события,
 * строки текста и кнопки-ссылки; ключ «одно сообщение на заказ и событие».
 * Наследник задаёт событие, переменные, текст и кнопки. Новый повод
 * написать о заказе — новый наследник с тегом {@see OrderMaxMessageTemplates::TAG}.
 *
 * @phpstan-import-type TemplateValues from EmailTemplateRenderer
 */
abstract class OrderMaxMessageTemplate
{
    abstract public function event(): ClientMaxEventEnum;

    /** Положено ли сообщение заказу в его текущем состоянии. */
    abstract public function applies(Order $order): bool;

    /**
     * Заказ — со связями {@see \App\Repositories\Order\OrderAcceptedEmailRepository::findForEmail()}.
     *
     * @param  CarbonInterface  $occurredAt  момент события (поступление в пункт выдачи и т. п.)
     */
    final public function build(Order $order, int $clientId, CarbonInterface $occurredAt): ClientMaxNotificationData
    {
        $values = $this->values($order, $occurredAt);

        return new ClientMaxNotificationData(
            clientId: $clientId,
            siteId: $order->site_id,
            customerUserId: StorefrontSites::isStorefrontSource($order->source) ? $order->user_id : null,
            event: $this->event(),
            text: MaxMessageText::join($this->lines($values)),
            buttons: $this->buttons($values),
            dedupeKey: $this->event()->value.':order:'.$order->id,
        );
    }

    /** @return TemplateValues */
    abstract protected function values(Order $order, CarbonInterface $occurredAt): array;

    /**
     * @param  TemplateValues  $values
     * @return list<string>
     */
    abstract protected function lines(array $values): array;

    /**
     * @param  TemplateValues  $values
     * @return list<MaxKeyboardButtonData>
     */
    abstract protected function buttons(array $values): array;

    /**
     * Кнопка-ссылка, если адрес есть.
     *
     * @return list<MaxKeyboardButtonData>
     */
    protected function linkButton(string $text, string $url): array
    {
        return $url === '' ? [] : [MaxKeyboardButtonData::link($text, $url)];
    }
}
