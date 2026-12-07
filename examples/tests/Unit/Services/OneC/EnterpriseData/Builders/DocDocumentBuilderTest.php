<?php

namespace Tests\Unit\Services\OneC\EnterpriseData\Builders;

use App\Services\OneC\EnterpriseData\Builders\DocDocumentBuilder;
use DOMDocument;
use DOMElement;
use PHPUnit\Framework\TestCase;

class DocDocumentBuilderTest extends TestCase
{
    private DOMDocument $dom;

    private DocDocumentBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $this->builder = new DocDocumentBuilder($this->dom);
    }

    public function test_build_creates_document_element_with_correct_type(): void
    {
        $data = $this->getMinimalData();

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');

        $this->assertInstanceOf(DOMElement::class, $element);
        $this->assertSame('Документ.ПоступлениеТоваровУслуг', $element->localName);
    }

    public function test_build_includes_key_properties(): void
    {
        $data = $this->getMinimalData();

        $element = $this->builder->build($data, 'Документ.РеализацияТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('КлючевыеСвойства', $xml);
        $this->assertStringContainsString('test-uuid-123', $xml);
        $this->assertStringContainsString('DOC-001', $xml);
        $this->assertStringContainsString('2026-03-01', $xml);
    }

    public function test_build_includes_organization(): void
    {
        $data = $this->getMinimalData();
        $data['organization'] = [
            'uuid' => 'org-uuid',
            'title' => 'ООО Тест',
            'inn' => '1234567890',
            'kpp' => '123456789',
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('Организация', $xml);
        $this->assertStringContainsString('ООО Тест', $xml);
        $this->assertStringContainsString('1234567890', $xml);
        $this->assertStringContainsString('123456789', $xml);
    }

    public function test_build_excludes_organization_when_null(): void
    {
        $data = $this->getMinimalData();
        unset($data['organization']);

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringNotContainsString('Организация', $xml);
    }

    public function test_build_includes_contractor(): void
    {
        $data = $this->getMinimalData();
        $data['company'] = [
            'uuid' => 'company-uuid',
            'title' => 'ООО Поставщик',
            'inn' => '0987654321',
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('Контрагент', $xml);
        $this->assertStringContainsString('ООО Поставщик', $xml);
    }

    public function test_build_includes_warehouse(): void
    {
        $data = $this->getMinimalData();
        $data['store'] = [
            'uuid' => 'store-uuid',
            'title' => 'Основной склад',
            'code' => 'WH-001',
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('Склад', $xml);
        $this->assertStringContainsString('Основной склад', $xml);
        $this->assertStringContainsString('WH-001', $xml);
    }

    public function test_build_always_includes_currency_rub(): void
    {
        $data = $this->getMinimalData();

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('Валюта', $xml);
        $this->assertStringContainsString('RUB', $xml);
    }

    public function test_build_includes_amount(): void
    {
        $data = $this->getMinimalData();
        $data['amount'] = 15000.50;

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('Сумма', $xml);
        $this->assertStringContainsString('15000.50', $xml);
    }

    public function test_build_includes_items_table(): void
    {
        $data = $this->getMinimalData();
        $data['items'] = [
            [
                'item' => ['uuid' => 'item-uuid', 'title' => 'Товар 1', 'sku' => 'SKU-001'],
                'quantity' => 10,
                'price' => 100.50,
                'amount' => 1005.00,
            ],
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('Товары', $xml);
        $this->assertStringContainsString('Строка', $xml);
        $this->assertStringContainsString('НомерСтроки', $xml);
        $this->assertStringContainsString('Количество', $xml);
        $this->assertStringContainsString('10.000', $xml);
        $this->assertStringContainsString('Цена', $xml);
        $this->assertStringContainsString('100.50', $xml);
        $this->assertStringContainsString('ЕдиницаИзмерения', $xml);
    }

    public function test_build_items_includes_nomenclature_data(): void
    {
        $data = $this->getMinimalData();
        $data['items'] = [
            [
                'item' => ['uuid' => 'item-uuid', 'title' => 'Болт М8', 'sku' => 'BLT-008'],
                'quantity' => 5,
                'price' => 50,
                'amount' => 250,
            ],
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringContainsString('ДанныеНоменклатуры', $xml);
        $this->assertStringContainsString('item-uuid', $xml);
        $this->assertStringContainsString('Болт М8', $xml);
        $this->assertStringContainsString('BLT-008', $xml);
    }

    public function test_build_multiple_items_with_correct_line_numbers(): void
    {
        $data = $this->getMinimalData();
        $data['items'] = [
            ['item' => null, 'quantity' => 1, 'price' => 10, 'amount' => 10],
            ['item' => null, 'quantity' => 2, 'price' => 20, 'amount' => 40],
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        // Line numbers start from 1
        $this->assertStringContainsString('>1<', $xml);
        $this->assertStringContainsString('>2<', $xml);
    }

    public function test_build_item_without_nomenclature_data(): void
    {
        $data = $this->getMinimalData();
        $data['items'] = [
            ['item' => null, 'quantity' => 3, 'price' => 100, 'amount' => 300],
        ];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringNotContainsString('ДанныеНоменклатуры', $xml);
        $this->assertStringContainsString('Количество', $xml);
    }

    public function test_build_empty_items_excludes_items_section(): void
    {
        $data = $this->getMinimalData();
        $data['items'] = [];

        $element = $this->builder->build($data, 'Документ.ПоступлениеТоваровУслуг');
        $xml = $this->elementToXml($element);

        $this->assertStringNotContainsString('Товары', $xml);
    }

    public function test_build_uses_custom_namespace(): void
    {
        $customNs = 'http://custom.ns/test';
        $builder = new DocDocumentBuilder($this->dom, $customNs);
        $data = $this->getMinimalData();

        $element = $builder->build($data, 'Документ.ПоступлениеТоваровУслуг');

        $this->assertSame($customNs, $element->namespaceURI);
    }

    private function getMinimalData(): array
    {
        return [
            'uuid' => 'test-uuid-123',
            'number' => 'DOC-001',
            'date' => '2026-03-01',
        ];
    }

    private function elementToXml(DOMElement $element): string
    {
        $this->dom->appendChild($element);

        return $this->dom->saveXML();
    }

    public function test_build_casts_scalars_and_tolerates_malformed_blocks(): void
    {
        $element = $this->builder->build([
            'uuid' => ['не строка'],
            'number' => 42,
            'organization' => 'не массив',
            'amount' => ['x'],
            'items' => [
                ['item' => ['uuid' => 'u-1', 'sku' => 777], 'quantity' => '2', 'price' => ['x']],
                'не строка',
            ],
        ], 'Документ.РеализацияТоваровУслуг');

        $xml = $this->dom->saveXML($element);

        $this->assertStringContainsString('<Номер>42</Номер>', $xml);
        $this->assertStringContainsString('<Ссылка/>', $xml);
        $this->assertStringContainsString('<Организация/>', $xml);
        $this->assertStringContainsString('<Сумма>0.00</Сумма>', $xml);
        $this->assertStringContainsString('<Артикул>777</Артикул>', $xml);
        $this->assertStringContainsString('<Количество>2.000</Количество>', $xml);
        $this->assertStringContainsString('<Цена>0.00</Цена>', $xml);
        $this->assertSame(2, substr_count($xml, '<Строка>'));
    }
}
