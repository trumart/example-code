<?php

namespace App\Services\OneC\EnterpriseData\Builders;

use DOMDocument;
use DOMElement;

/**
 * Билдер для формирования элементов документов в формате EnterpriseData
 * (Документ.ПоступлениеТоваровУслуг, Документ.РеализацияТоваровУслуг)
 */
class DocDocumentBuilder
{
    private DOMDocument $dom;

    private string $namespace;

    public function __construct(DOMDocument $dom, string $namespace = MessageBuilder::NS_BODY)
    {
        $this->dom = $dom;
        $this->namespace = $namespace;
    }

    /**
     * Построить элемент документа из данных
     *
     * @param  array<string, mixed>  $data  Данные от DocMapper
     * @param  string  $documentType  Тип документа (Документ.ПоступлениеТоваровУслуг или Документ.РеализацияТоваровУслуг)
     */
    public function build(array $data, string $documentType): DOMElement
    {
        // Создаём элемент документа
        $doc = $this->createElement($documentType);

        // Ключевые свойства
        $keyProps = $this->buildKeyProperties($data);
        $doc->appendChild($keyProps);

        // Организация
        if (isset($data['organization'])) {
            $org = $this->buildOrganization($this->section($data['organization']));
            $doc->appendChild($org);
        }

        // Контрагент
        if (isset($data['company'])) {
            $contractor = $this->buildContractor($this->section($data['company']));
            $doc->appendChild($contractor);
        }

        // Склад
        if (isset($data['store'])) {
            $warehouse = $this->buildWarehouse($this->section($data['store']));
            $doc->appendChild($warehouse);
        }

        // Валюта (по умолчанию рубли)
        $currency = $this->buildCurrency();
        $doc->appendChild($currency);

        // Сумма документа
        if (isset($data['amount'])) {
            $amount = $this->createElement('Сумма', number_format($this->number($data['amount']), 2, '.', ''));
            $doc->appendChild($amount);
        }

        // Табличная часть: Товары
        if (! empty($data['items'])) {
            $items = $this->buildDocItems(
                is_array($data['items']) ? array_map($this->section(...), $data['items']) : [],
                isset($data['sale_vat']) ? $this->section($data['sale_vat']) : [],
            );
            $doc->appendChild($items);
        }

        return $doc;
    }

    /**
     * Построить блок КлючевыеСвойства
     *
     * @param  array<string, mixed>  $data
     */
    private function buildKeyProperties(array $data): DOMElement
    {
        $keyProps = $this->createElement('КлючевыеСвойства');

        // UUID документа
        if (isset($data['uuid'])) {
            $ref = $this->createElement('Ссылка', $this->text($data['uuid']));
            $keyProps->appendChild($ref);
        }

        // Порядок элементов в КлючевыеСвойства важен (XSD sequence):
        // Ссылка → Дата → Номер. Нарушение порядка ломает валидацию XDTO в 1С.
        if (isset($data['date'])) {
            $date = $this->createElement('Дата', $this->text($data['date']));
            $keyProps->appendChild($date);
        }

        if (isset($data['number'])) {
            $number = $this->createElement('Номер', $this->text($data['number']));
            $keyProps->appendChild($number);
        }

        return $keyProps;
    }

    /**
     * Построить блок Организация
     *
     * @param  array<string, mixed>  $orgData
     */
    private function buildOrganization(array $orgData): DOMElement
    {
        $org = $this->createElement('Организация');

        if (isset($orgData['uuid'])) {
            $ref = $this->createElement('Ссылка', $this->text($orgData['uuid']));
            $org->appendChild($ref);
        }

        if (isset($orgData['title'])) {
            $title = $this->createElement('Наименование', $this->text($orgData['title']));
            $org->appendChild($title);
        }

        if (isset($orgData['inn'])) {
            $inn = $this->createElement('ИНН', $this->text($orgData['inn']));
            $org->appendChild($inn);
        }

        if (isset($orgData['kpp'])) {
            $kpp = $this->createElement('КПП', $this->text($orgData['kpp']));
            $org->appendChild($kpp);
        }

        return $org;
    }

    /**
     * Построить блок Контрагент
     *
     * @param  array<string, mixed>  $companyData
     */
    private function buildContractor(array $companyData): DOMElement
    {
        $contractor = $this->createElement('Контрагент');

        if (isset($companyData['uuid'])) {
            $ref = $this->createElement('Ссылка', $this->text($companyData['uuid']));
            $contractor->appendChild($ref);
        }

        if (isset($companyData['title'])) {
            $title = $this->createElement('Наименование', $this->text($companyData['title']));
            $contractor->appendChild($title);
        }

        if (isset($companyData['inn'])) {
            $inn = $this->createElement('ИНН', $this->text($companyData['inn']));
            $contractor->appendChild($inn);
        }

        return $contractor;
    }

    /**
     * Построить блок Склад
     *
     * @param  array<string, mixed>  $storeData
     */
    private function buildWarehouse(array $storeData): DOMElement
    {
        $warehouse = $this->createElement('Склад');

        if (isset($storeData['uuid'])) {
            $ref = $this->createElement('Ссылка', $this->text($storeData['uuid']));
            $warehouse->appendChild($ref);
        }

        if (isset($storeData['title'])) {
            $title = $this->createElement('Наименование', $this->text($storeData['title']));
            $warehouse->appendChild($title);
        }

        if (isset($storeData['code'])) {
            $code = $this->createElement('Код', $this->text($storeData['code']));
            $warehouse->appendChild($code);
        }

        return $warehouse;
    }

    /**
     * Построить блок Валюта (по умолчанию рубли)
     */
    private function buildCurrency(): DOMElement
    {
        $currency = $this->createElement('Валюта');
        $currencyCode = $this->createElement('Код', 'RUB');
        $currency->appendChild($currencyCode);

        return $currency;
    }

    /**
     * Построить табличную часть Товары
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $saleVat
     */
    private function buildDocItems(array $items, array $saleVat): DOMElement
    {
        $itemsNode = $this->createElement('Товары');

        foreach ($items as $index => $item) {
            $itemNode = $this->createElement('Строка');

            // Номер строки
            $lineNum = $this->createElement('НомерСтроки', (string) ($index + 1));
            $itemNode->appendChild($lineNum);

            // Данные номенклатуры
            if (isset($item['item']) && $item['item']) {
                $nomenclature = $this->buildNomenclature($this->section($item['item']));
                $itemNode->appendChild($nomenclature);
            }

            // Количество
            if (isset($item['quantity'])) {
                $qty = $this->createElement('Количество', number_format($this->number($item['quantity']), 3, '.', ''));
                $itemNode->appendChild($qty);
            }

            // Цена
            if (isset($item['price'])) {
                $price = $this->createElement('Цена', number_format($this->number($item['price']), 2, '.', ''));
                $itemNode->appendChild($price);
            }

            // Сумма
            if (isset($item['amount'])) {
                $amount = $this->createElement('Сумма', number_format($this->number($item['amount']), 2, '.', ''));
                $itemNode->appendChild($amount);
            }

            // Единица измерения (по умолчанию шт)
            $unit = $this->buildUnit();
            $itemNode->appendChild($unit);

            if ($saleVat !== []) {
                $applied = (bool) ($saleVat['applied'] ?? false);
                $vat = $this->createElement('СтавкаНДС');
                if ($applied) {
                    $vat->appendChild($this->createElement('Ставка', $this->text($saleVat['rate'] ?? 0)));
                }
                $vat->appendChild($this->createElement('РасчетнаяСтавка', 'false'));
                $vat->appendChild($this->createElement('НеОблагается', $applied ? 'false' : 'true'));
                $vat->appendChild($this->createElement('ВидСтавки', $applied ? 'Общая' : 'БезНДС'));
                $itemNode->appendChild($vat);
                if ($applied) {
                    $itemNode->appendChild($this->createElement('СуммаНДС', number_format($this->number($item['vat_amount'] ?? 0), 2, '.', '')));
                }
            }

            $itemsNode->appendChild($itemNode);
        }

        return $itemsNode;
    }

    /**
     * Построить блок ДанныеНоменклатуры
     *
     * @param  array<string, mixed>  $itemData
     */
    private function buildNomenclature(array $itemData): DOMElement
    {
        $nomenclature = $this->createElement('ДанныеНоменклатуры');

        if (isset($itemData['uuid'])) {
            $nomRef = $this->createElement('Ссылка', $this->text($itemData['uuid']));
            $nomenclature->appendChild($nomRef);
        }

        if (isset($itemData['title'])) {
            $nomTitle = $this->createElement('Наименование', $this->text($itemData['title']));
            $nomenclature->appendChild($nomTitle);
        }

        if (isset($itemData['sku'])) {
            $sku = $this->createElement('Артикул', $this->text($itemData['sku']));
            $nomenclature->appendChild($sku);
        }

        return $nomenclature;
    }

    /**
     * Построить блок ЕдиницаИзмерения (по умолчанию штуки)
     */
    private function buildUnit(): DOMElement
    {
        $unit = $this->createElement('ЕдиницаИзмерения');
        $unitCode = $this->createElement('Код', '796'); // ОКЕИ код для штук
        $unit->appendChild($unitCode);

        return $unit;
    }

    /**
     * Текст элемента из значения данных: скаляр как строка (как при прежней передаче в ?string), прочее — без значения.
     */
    private function text(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Число из значения данных (как приведение `(float)`); нескалярное — ноль.
     */
    private function number(mixed $value): float
    {
        return is_scalar($value) ? (float) $value : 0.0;
    }

    /**
     * Вложенный блок данных маппера; не массив — пустой блок.
     *
     * @return array<string, mixed>
     */
    private function section(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * Создать элемент в namespace
     */
    private function createElement(string $name, ?string $value = null): DOMElement
    {
        if ($value !== null) {
            $escapedValue = htmlspecialchars($value, ENT_XML1, 'UTF-8');

            return $this->dom->createElementNS($this->namespace, $name, $escapedValue);
        }

        return $this->dom->createElementNS($this->namespace, $name);
    }
}
