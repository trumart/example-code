<?php

declare(strict_types=1);

namespace App\Services\Max\Notifications\Templates;

use App\Enums\Max\ClientMaxEventEnum;

/**
 * Реестр шаблонов уведомлений о заказе по событию (Strategy).
 */
class OrderMaxMessageTemplates
{
    /** Тег контейнера, под которым регистрируются шаблоны. */
    public const TAG = 'max.order_message_templates';

    /** @var array<string, OrderMaxMessageTemplate> */
    private array $byEvent = [];

    /** @param  iterable<OrderMaxMessageTemplate>  $templates */
    public function __construct(iterable $templates)
    {
        foreach ($templates as $template) {
            $this->byEvent[$template->event()->value] = $template;
        }
    }

    public function for(ClientMaxEventEnum $event): ?OrderMaxMessageTemplate
    {
        return $this->byEvent[$event->value] ?? null;
    }
}
