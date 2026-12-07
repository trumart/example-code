<?php

declare(strict_types=1);

namespace Portfolio\XmlFeed;

use App\Services\ContrXmlFeed\Parsers\AbstractYmlFeedParser;
use SimpleXMLElement;

require_once __DIR__.'/../app/Services/ContrXmlFeed/Parsers/Contracts/ContrFeedParserContract.php';
require_once __DIR__.'/../app/Services/ContrXmlFeed/Parsers/AbstractYmlFeedParser.php';

final class DemoYmlFeedParser extends AbstractYmlFeedParser
{
    public function format(): string
    {
        return 'demo-yml';
    }

    protected function buildRow(SimpleXMLElement $item): ?array
    {
        $code = $this->stringOrNull($item['id'] ?? null);

        if ($code === null) {
            return null;
        }

        return [
            'code' => $code,
            'name' => $this->stringOrNull($item->name),
            'price' => $this->number($item->price),
            'available' => $this->stringOrNull($item['available'] ?? null) === 'true',
            'attributes' => $this->params($item),
        ];
    }
}
