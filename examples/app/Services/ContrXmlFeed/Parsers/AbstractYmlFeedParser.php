<?php

namespace App\Services\ContrXmlFeed\Parsers;

use App\Services\ContrXmlFeed\Parsers\Contracts\ContrFeedParserContract;

/**
 * Общий разбор YML-выгрузок поставщиков (Template Method).
 *
 * Потоковое чтение офферов, проверка формата и разбор параметров, картинок и
 * чисел — здесь; как оффер превращается в строку прайса (закупочная цена,
 * наличие, срок поставки, характеристики), решает наследник в {@see buildRow()}.
 */
abstract class AbstractYmlFeedParser implements ContrFeedParserContract
{
    /**
     * Элемент позиции прайса.
     */
    protected const ITEM_ELEMENT = 'offer';

    /**
     * Строка прайса из оффера или null, если оффер в прайс не попадает.
     *
     * @return array<string, mixed>|null
     */
    abstract protected function buildRow(\SimpleXMLElement $item): ?array;

    public function invalidMessage(): string
    {
        return 'Невалидный XML';
    }

    /**
     * Проверить, что содержимое — разбираемая выгрузка: в ней есть хотя бы
     * одна читаемая позиция.
     */
    public function validate(string $content): bool
    {
        if (! str_contains($content, '<'.self::ITEM_ELEMENT)) {
            return false;
        }

        return $this->firstItem($content) !== null;
    }

    /**
     * Разобрать выгрузку в строки прайса.
     *
     * Читаем потоково: помимо офферов в выгрузке справочник категорий, описания
     * и картинки. SimpleXML загружает только текущую позицию.
     *
     * @param  int|null  $limit  Ограничение количества строк (для предпросмотра)
     * @return array<int, array<string, mixed>>
     */
    public function parse(string $content, ?int $limit = null): array
    {
        $rows = [];
        $items = $this->items($content);

        foreach ($items as $item) {
            $row = $this->buildRow($item);

            if ($row === null) {
                continue;
            }

            $rows[] = $row;

            if ($limit !== null && count($rows) >= $limit) {
                return $rows;
            }
        }

        // Оборванная закачка: без проверки прайс тихо терял последнюю целую позицию
        // и принимал недописанную. Исключение уводит выгрузку на повторную закачку.
        if (! $items->getReturn()) {
            throw new \Exception($this->invalidMessage());
        }

        return $rows;
    }

    /**
     * Позиции прайса по одной.
     *
     * @return \Generator<int, \SimpleXMLElement, mixed, bool> Отдаёт позиции; результат — дочитан ли документ до конца
     */
    protected function items(string $content): \Generator
    {
        $reader = new \XMLReader;
        $previous = libxml_use_internal_errors(true);
        $readerFailed = false;
        libxml_clear_errors();

        try {
            if (@$reader->XML($content) === false) {
                return false;
            }

            while (@$reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->name !== self::ITEM_ELEMENT) {
                    continue;
                }

                // Обрыв XMLReader замечает с опережением: `readOuterXml()` дочитывает
                // документ вперёд и упирается в обрыв, ещё отдавая позицию из
                // прочитанного куска. Запоминаем это до разбора самой позиции —
                // её собственные ошибки обрывом документа не считаются
                $outerXml = $reader->readOuterXml();
                $readerFailed = $readerFailed || $this->stoppedOnFatalError();
                $item = simplexml_load_string($outerXml);
                libxml_clear_errors();

                if ($item === false) {
                    continue;
                }

                yield $item;
            }

            return ! $readerFailed && ! $this->stoppedOnFatalError();
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Остановился ли XMLReader на фатальной ошибке, а не на конце документа.
     */
    protected function stoppedOnFatalError(): bool
    {
        foreach (libxml_get_errors() as $error) {
            if ($error->level === LIBXML_ERR_FATAL) {
                return true;
            }
        }

        return false;
    }

    /**
     * Первая позиция выгрузки — для проверки формата без разбора всего прайса.
     */
    protected function firstItem(string $content): ?\SimpleXMLElement
    {
        foreach ($this->items($content) as $item) {
            return $item;
        }

        return null;
    }

    /**
     * Параметры позиции парами «имя → значение» с единицей измерения.
     *
     * Повторы имён сохраняем, чтобы не потерять многозначные характеристики.
     *
     * @return array<int, array{name: string, value: string, unit: string|null}>
     */
    protected function params(\SimpleXMLElement $item): array
    {
        $params = [];

        foreach ($item->param as $param) {
            $name = $this->stringOrNull($param['name'] ?? null);
            $value = $this->stringOrNull($param);

            if ($name === null || $value === null) {
                continue;
            }

            $params[] = [
                'name' => $name,
                'value' => $value,
                'unit' => $this->stringOrNull($param['unit'] ?? null),
            ];
        }

        return $params;
    }

    /**
     * @param  array<int, string>  $lines
     */
    protected function addLine(array &$lines, ?string $line): void
    {
        if ($line === null || in_array($line, $lines, true)) {
            return;
        }

        $lines[] = $line;
    }

    /**
     * Числовое значение параметра по имени: вес и объём поставщики передают и с точкой,
     * и с запятой («1,8» и «0.100»).
     */
    protected function param(\SimpleXMLElement $item, string $name): ?float
    {
        foreach ($item->param as $param) {
            if ($this->stringOrNull($param['name'] ?? null) !== $name) {
                continue;
            }

            $value = str_replace(',', '.', (string) $this->stringOrNull($param));

            return is_numeric($value) ? (float) $value : null;
        }

        return null;
    }

    /**
     * Все картинки позиции одной строкой — так их принимает импорт фотографий.
     */
    protected function pictures(\SimpleXMLElement $item): ?string
    {
        $urls = [];

        foreach ($item->picture as $picture) {
            $url = $this->stringOrNull($picture);

            if ($url !== null && ! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        return $urls === [] ? null : implode("\n", $urls);
    }

    protected function number(mixed $value): float
    {
        $clean = $this->stringOrNull($value);

        return is_numeric($clean) ? max(0, (float) $clean) : 0.0;
    }

    protected function stringOrNull(mixed $value): ?string
    {
        if ($value instanceof \SimpleXMLElement) {
            $value = (string) $value;
        }

        if (! is_scalar($value)) {
            return null;
        }

        $string = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');

        return $string === '' ? null : $string;
    }
}
