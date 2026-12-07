<?php

declare(strict_types=1);

use Portfolio\XmlFeed\DemoYmlFeedParser;

require_once __DIR__.'/DemoYmlFeedParser.php';

if (! extension_loaded('xmlreader') || ! extension_loaded('simplexml')) {
    fwrite(STDERR, "Нужны расширения PHP XMLReader и SimpleXML.\n");
    exit(2);
}

$path = $argv[1] ?? __DIR__.'/fixtures/catalog.xml';
$limit = isset($argv[2]) ? filter_var($argv[2], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : null;

if ($argc > 3 || $limit === false) {
    fwrite(STDERR, "Использование: php demo.php [путь к XML [лимит строк]]\n");
    exit(2);
}

if (! is_file($path) || ! is_readable($path) || ($content = file_get_contents($path)) === false) {
    fwrite(STDERR, "Не удалось прочитать файл.\n");
    exit(1);
}

try {
    $rows = (new DemoYmlFeedParser)->parse($content, $limit);
    echo json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
} catch (Exception $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
