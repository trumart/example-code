<?php

namespace App\Services\ContrXmlFeed\Parsers\Contracts;

/**
 * Собственный парсер выгрузки поставщика (Strategy).
 *
 * Формат, который не описывается плоским XPath-маппингом, получает свой
 * класс и строку в реестре ({@see \App\Providers\AppServiceProvider}) —
 * конвейер обработки фида при этом не меняется.
 */
interface ContrFeedParserContract
{
    /**
     * Формат фида, который разбирает парсер (`ContrXmlFeed::FORMAT_*`).
     */
    public function format(): string;

    /**
     * Текст ошибки для невалидной выгрузки — уходит в статус и лог фида.
     */
    public function invalidMessage(): string;

    /**
     * Проверить, что содержимое — разбираемая выгрузка этого формата.
     */
    public function validate(string $content): bool;

    /**
     * Разобрать выгрузку в строки прайса.
     *
     * @param  int|null  $limit  Ограничение количества строк (для предпросмотра)
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $content, ?int $limit = null): array;
}
