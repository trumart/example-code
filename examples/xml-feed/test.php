<?php

declare(strict_types=1);

use Portfolio\XmlFeed\DemoYmlFeedParser;

require_once __DIR__.'/DemoYmlFeedParser.php';

$parser = new DemoYmlFeedParser;
$fixture = file_get_contents(__DIR__.'/fixtures/catalog.xml');

if ($fixture === false) {
    throw new RuntimeException('Не удалось прочитать тестовый XML.');
}

$check = static function (bool $passed, string $scenario): void {
    if (! $passed) {
        throw new RuntimeException('Ошибка: '.$scenario);
    }

    echo 'OK ', $scenario, PHP_EOL;
};

$rows = $parser->parse($fixture);
$check(array_column($rows, 'code') === ['DEMO-01', 'DEMO-02'], 'пропуск позиции без кода');
$check($rows[0]['price'] === 2490.5 && $rows[1]['available'] === false, 'разбор цены и доступности');
$check(
    array_column($rows[0]['attributes'], 'name') === ['Материал', 'Цвет', 'Цвет', 'Высота']
    && $rows[0]['attributes'][3]['unit'] === 'см',
    'повторяющиеся характеристики и единица измерения',
);
$check($parser->parse($fixture, 1) === [$rows[0]], 'лимит предпросмотра');

$offers = [];

for ($index = 1; $index <= 40; $index++) {
    $offers[] = '<offer id="DEMO-'.$index.'"><name>'.str_repeat('Товар ', 60).'</name><price>100</price></offer>';
}

$truncated = '<yml_catalog><shop><offers>'.implode('', $offers).'<offer id="BROKEN"><name>Обрыв';
$error = null;

try {
    $parser->parse($truncated);
} catch (Exception $exception) {
    $error = $exception->getMessage();
}

$check($error === $parser->invalidMessage(), 'ошибка при полном разборе оборванного XML');
$check(array_column($parser->parse($truncated, 1), 'code') === ['DEMO-1'], 'предпросмотр до места обрыва XML');
