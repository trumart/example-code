<?php

namespace Tests\Unit\Services\OneC\EnterpriseData\Builders;

use App\Services\OneC\EnterpriseData\Builders\MessageBuilder;
use DOMDocument;
use DOMElement;
use PHPUnit\Framework\TestCase;

class MessageBuilderTest extends TestCase
{
    private MessageBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->builder = new MessageBuilder;
    }

    public function test_constructor_creates_valid_xml_document(): void
    {
        $xml = $this->builder->toXml();

        $this->assertNotEmpty($xml);
        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $xml);
    }

    public function test_document_has_message_root_element(): void
    {
        $xml = $this->builder->toXml();

        $this->assertStringContainsString('msg:Message', $xml);
        $this->assertStringContainsString(MessageBuilder::NS_MESSAGE, $xml);
    }

    public function test_document_has_header_with_format(): void
    {
        $xml = $this->builder->toXml();

        $this->assertStringContainsString('msg:Header', $xml);
        $this->assertStringContainsString('msg:Format', $xml);
        $this->assertStringContainsString('EnterpriseData/'.MessageBuilder::FORMAT_VERSION, $xml);
    }

    public function test_document_has_header_with_creation_date(): void
    {
        $xml = $this->builder->toXml();

        $this->assertStringContainsString('msg:CreationDate', $xml);
        $this->assertStringContainsString(date('Y-m-d'), $xml);
    }

    public function test_document_has_header_with_available_version(): void
    {
        $xml = $this->builder->toXml();

        $this->assertStringContainsString('msg:AvailableVersion', $xml);
        $this->assertStringContainsString(MessageBuilder::FORMAT_VERSION, $xml);
    }

    public function test_document_has_body_element(): void
    {
        $xml = $this->builder->toXml();

        $this->assertStringContainsString('Body', $xml);
        $this->assertStringContainsString(MessageBuilder::NS_BODY, $xml);
    }

    public function test_get_document_returns_dom_document(): void
    {
        $this->assertInstanceOf(DOMDocument::class, $this->builder->getDocument());
    }

    public function test_get_body_returns_dom_element(): void
    {
        $this->assertInstanceOf(DOMElement::class, $this->builder->getBody());
    }

    public function test_append_to_body_adds_element(): void
    {
        $element = $this->builder->createElement('TestElement', 'TestValue');
        $result = $this->builder->appendToBody($element);

        $this->assertSame($this->builder, $result);

        $xml = $this->builder->toXml();
        $this->assertStringContainsString('TestElement', $xml);
        $this->assertStringContainsString('TestValue', $xml);
    }

    public function test_append_to_body_imports_element_from_another_document(): void
    {
        $otherDom = new DOMDocument;
        $element = $otherDom->createElementNS(MessageBuilder::NS_BODY, 'ExternalElement', 'ExternalValue');
        $otherDom->appendChild($element);

        $this->builder->appendToBody($element);

        $xml = $this->builder->toXml();
        $this->assertStringContainsString('ExternalElement', $xml);
        $this->assertStringContainsString('ExternalValue', $xml);
    }

    public function test_create_element_without_value(): void
    {
        $element = $this->builder->createElement('EmptyElement');

        $this->assertInstanceOf(DOMElement::class, $element);
        $this->assertSame('EmptyElement', $element->localName);
        $this->assertEmpty($element->textContent);
    }

    public function test_create_element_with_value(): void
    {
        $element = $this->builder->createElement('NamedElement', 'SomeValue');

        $this->assertSame('NamedElement', $element->localName);
        $this->assertSame('SomeValue', $element->textContent);
    }

    public function test_create_element_escapes_special_characters(): void
    {
        $element = $this->builder->createElement('Escaped', 'Value with <special> & "chars"');
        $this->builder->appendToBody($element);

        $xml = $this->builder->toXml();
        $this->assertStringContainsString('&amp;', $xml);
        $this->assertStringContainsString('&lt;special&gt;', $xml);
    }

    public function test_save_to_file_creates_file(): void
    {
        $filepath = sys_get_temp_dir().'/message_builder_test_'.uniqid().'.xml';

        try {
            $result = $this->builder->saveToFile($filepath);

            $this->assertTrue($result);
            $this->assertFileExists($filepath);

            $content = file_get_contents($filepath);
            $this->assertStringContainsString('msg:Message', $content);
        } finally {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
        }
    }

    public function test_save_to_file_creates_directory_if_not_exists(): void
    {
        $dir = sys_get_temp_dir().'/message_builder_test_dir_'.uniqid();
        $filepath = $dir.'/test.xml';

        try {
            $result = $this->builder->saveToFile($filepath);

            $this->assertTrue($result);
            $this->assertFileExists($filepath);
        } finally {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
        }
    }

    public function test_format_version_constant(): void
    {
        $this->assertSame('1.20', MessageBuilder::FORMAT_VERSION);
    }

    public function test_ns_message_constant(): void
    {
        $this->assertSame('http://www.1c.ru/SSL/Exchange/Message', MessageBuilder::NS_MESSAGE);
    }

    public function test_ns_body_constant(): void
    {
        $this->assertSame('http://v8.1c.ru/edi/edi_stnd/EnterpriseData/1.20', MessageBuilder::NS_BODY);
    }

    public function test_document_has_xs_and_xsi_namespaces(): void
    {
        $xml = $this->builder->toXml();

        $this->assertStringContainsString('xmlns:xs="http://www.w3.org/2001/XMLSchema"', $xml);
        $this->assertStringContainsString('xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"', $xml);
    }

    public function test_multiple_elements_appended_to_body(): void
    {
        $this->builder->appendToBody($this->builder->createElement('First', 'A'));
        $this->builder->appendToBody($this->builder->createElement('Second', 'B'));
        $this->builder->appendToBody($this->builder->createElement('Third', 'C'));

        $xml = $this->builder->toXml();
        $this->assertStringContainsString('First', $xml);
        $this->assertStringContainsString('Second', $xml);
        $this->assertStringContainsString('Third', $xml);
    }
}
