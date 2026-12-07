<?php

namespace App\Services\OneC\EnterpriseData\Builders;

use DOMDocument;
use DOMElement;

/**
 * Билдер для формирования обёртки Message в формате EnterpriseData
 */
class MessageBuilder
{
    /**
     * Версия формата EnterpriseData
     */
    public const FORMAT_VERSION = '1.20';

    /**
     * Namespace для Message
     */
    public const NS_MESSAGE = 'http://www.1c.ru/SSL/Exchange/Message';

    /**
     * Namespace для Body (EnterpriseData)
     */
    public const NS_BODY = 'http://v8.1c.ru/edi/edi_stnd/EnterpriseData/1.20';

    /**
     * Prefix для Message namespace
     */
    public const NS_MESSAGE_PREFIX = 'msg';

    private DOMDocument $dom;

    private DOMElement $body;

    public function __construct()
    {
        $this->initDocument();
    }

    /**
     * Инициализация XML документа с базовой структурой Message
     */
    private function initDocument(): void
    {
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $this->dom->formatOutput = true;

        // Создаём корневой элемент Message
        $message = $this->dom->createElementNS(self::NS_MESSAGE, self::NS_MESSAGE_PREFIX.':Message');

        // Добавляем namespace для xs и xsi (как в примере)
        $message->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xs', 'http://www.w3.org/2001/XMLSchema');
        $message->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');

        $this->dom->appendChild($message);

        // Создаём Header
        $header = $this->createHeader();
        $message->appendChild($header);

        // Создаём Body
        $this->body = $this->dom->createElementNS(self::NS_BODY, 'Body');
        $message->appendChild($this->body);
    }

    /**
     * Создать элемент Header
     */
    private function createHeader(): DOMElement
    {
        $header = $this->dom->createElementNS(self::NS_MESSAGE, self::NS_MESSAGE_PREFIX.':Header');

        // Format
        $format = $this->dom->createElementNS(
            self::NS_MESSAGE,
            self::NS_MESSAGE_PREFIX.':Format',
            'http://v8.1c.ru/edi/edi_stnd/EnterpriseData/'.self::FORMAT_VERSION
        );
        $header->appendChild($format);

        // CreationDate
        $creationDate = $this->dom->createElementNS(
            self::NS_MESSAGE,
            self::NS_MESSAGE_PREFIX.':CreationDate',
            date('Y-m-d\TH:i:s')
        );
        $header->appendChild($creationDate);

        // AvailableVersion
        $availableVersion = $this->dom->createElementNS(
            self::NS_MESSAGE,
            self::NS_MESSAGE_PREFIX.':AvailableVersion',
            self::FORMAT_VERSION
        );
        $header->appendChild($availableVersion);

        return $header;
    }

    /**
     * Получить DOMDocument
     */
    public function getDocument(): DOMDocument
    {
        return $this->dom;
    }

    /**
     * Получить элемент Body для добавления дочерних элементов
     */
    public function getBody(): DOMElement
    {
        return $this->body;
    }

    /**
     * Добавить элемент в Body
     */
    public function appendToBody(DOMElement $element): self
    {
        // Импортируем элемент в наш документ если он из другого документа
        if ($element->ownerDocument !== $this->dom) {
            $element = $this->dom->importNode($element, true);
        }

        $this->body->appendChild($element);

        return $this;
    }

    /**
     * Получить итоговый XML как строку
     */
    public function toXml(): string
    {
        return $this->dom->saveXML();
    }

    /**
     * Сохранить XML в файл
     */
    public function saveToFile(string $filepath): bool
    {
        $dir = dirname($filepath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $this->dom->save($filepath) !== false;
    }

    /**
     * Создать новый элемент в namespace Body
     */
    public function createElement(string $name, ?string $value = null): DOMElement
    {
        if ($value !== null) {
            return $this->dom->createElementNS(self::NS_BODY, $name, htmlspecialchars($value, ENT_XML1, 'UTF-8'));
        }

        return $this->dom->createElementNS(self::NS_BODY, $name);
    }
}
