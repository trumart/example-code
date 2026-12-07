<?php

namespace App\Services\BankStatementImport;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * @phpstan-type FieldMapping array{column: int|string, type: string, format?: string|null, required?: bool}
 * @phpstan-type StatementMapping array{
 *     date_format?: string|null,
 *     decimal_separator?: string,
 *     skip_rows?: array{first?: int, last?: int},
 *     row_types?: array{summary?: array{condition: string, column_index: int|string}},
 *     mapping: array<string, FieldMapping>
 * }
 */
class BankStatementExcelParser
{
    /** Соответствие форматов даты из интерфейса форматам PHP. `auto` — определять по значению. */
    private const DATE_FORMATS = [
        'd.m.Y' => 'd.m.Y',
        'Y-m-d' => 'Y-m-d',
        'd/m/Y' => 'd/m/Y',
        'm/d/Y' => 'm/d/Y',
        'excel_date' => 'excel_date',
        'auto' => null,
    ];

    /** Формат даты всего шаблона: применяется к полям, у которых свой формат не задан. */
    private ?string $dateFormat = null;

    /** Разделитель дробной части в шаблоне: `comma` (1 234,56) или `dot` (1,234.56). */
    private string $decimalSeparator = 'comma';

    /**
     * Прочитать пример выписки: заголовки колонок и первую строку данных.
     *
     * Нужен экрану настройки маппинга — по заголовкам колонки сопоставляются
     * автоматически, а первая строка данных показывается как пример значения.
     *
     * @param  int  $headerRows  Сколько первых строк занимает заголовок
     * @return array{columns: array<int, array{index: int, letter: string, header: string}>, sample: array<int, string>, total_rows: int}
     *
     * @throws \Exception
     */
    public function readSample(string $filePath, int $headerRows = 1): array
    {
        if (! file_exists($filePath)) {
            throw new \Exception("Файл не найден: {$filePath}");
        }

        $rows = array_values(IOFactory::load($filePath)->getActiveSheet()->toArray(null, true, true, false));

        if ($rows === []) {
            throw new \Exception('Файл пустой — не из чего определять колонки');
        }

        $headerRows = max(0, $headerRows);
        $headerRow = $headerRows > 0 ? ($rows[$headerRows - 1] ?? []) : [];
        $dataRow = $rows[$headerRows] ?? [];

        $width = max(count($headerRow), count($dataRow), 1);

        $columns = [];
        $sample = [];

        for ($index = 0; $index < $width; $index++) {
            $rawHeader = $headerRow[$index] ?? '';
            $header = trim(is_scalar($rawHeader) ? (string) $rawHeader : '');

            $columns[] = [
                'index' => $index,
                'letter' => $this->columnIndexToLetter($index),
                'header' => $header !== '' ? $header : 'колонка '.($index + 1),
            ];

            $rawValue = $dataRow[$index] ?? '';
            $sample[] = trim(is_scalar($rawValue) ? (string) $rawValue : '');
        }

        return [
            'columns' => $columns,
            'sample' => $sample,
            'total_rows' => max(0, count($rows) - $headerRows),
        ];
    }

    /**
     * Распарсить Excel файл с банковской выпиской
     *
     * @param  string  $filePath  Путь к файлу
     * @param  array<string, mixed>  $mapping  Конфигурация маппинга полей
     * @return array<int, array<string, mixed>> Массив нормализованных транзакций
     *
     * @throws \Exception
     */
    public function parse(string $filePath, array $mapping): array
    {
        if (! file_exists($filePath)) {
            throw new \Exception("Файл не найден: {$filePath}");
        }

        // Загружаем Excel файл
        /** @var StatementMapping $mapping */
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        $this->dateFormat = is_string($mapping['date_format'] ?? null) ? $mapping['date_format'] : null;
        $this->decimalSeparator = ($mapping['decimal_separator'] ?? 'comma') === 'dot' ? 'dot' : 'comma';

        $transactions = [];
        $skipFirst = $mapping['skip_rows']['first'] ?? 0;
        $skipLast = $mapping['skip_rows']['last'] ?? 0;
        $totalRows = count($rows);

        $rowIndex = 0;
        foreach ($rows as $rowNumber => $row) {
            $rowIndex++;

            // Пропускаем первые строки (заголовки)
            if ($rowIndex <= $skipFirst) {
                continue;
            }

            // Пропускаем последние строки
            if ($skipLast > 0 && $rowIndex > ($totalRows - $skipLast)) {
                continue;
            }

            // Определяем тип строки
            $rowType = $this->detectRowType($row, $mapping);

            // Пропускаем итоговые строки
            if ($rowType === 'summary') {
                continue;
            }

            // Извлекаем транзакцию
            try {
                $transaction = $this->extractTransaction($row, $mapping);

                // Валидация обязательных полей
                if ($this->isValidTransaction($transaction, $mapping)) {
                    $transactions[] = $transaction;
                }
            } catch (\Throwable $e) {
                // Логируем ошибку, но продолжаем парсинг
                \Log::warning("Ошибка парсинга строки {$rowNumber}", [
                    'error' => $e->getMessage(),
                    'row' => $row,
                ]);
            }
        }

        return $transactions;
    }

    /**
     * Определить тип строки (summary, transaction)
     */
    /**
     * @param  array<array-key, mixed>  $row
     * @param  StatementMapping  $mapping
     */
    protected function detectRowType(array $row, array $mapping): string
    {
        if (! isset($mapping['row_types'])) {
            return 'transaction';
        }

        // Проверяем условие для summary
        if (isset($mapping['row_types']['summary'])) {
            $summaryRule = $mapping['row_types']['summary'];

            if ($summaryRule['condition'] === 'column_empty') {
                $columnIndex = $this->resolveColumnIndex($summaryRule['column_index']);
                if (empty($row[$columnIndex])) {
                    return 'summary';
                }
            }
        }

        return 'transaction';
    }

    /**
     * Извлечь транзакцию из строки
     */
    /**
     * @param  array<array-key, mixed>  $row
     * @param  StatementMapping  $mapping
     * @return array<string, mixed>
     */
    protected function extractTransaction(array $row, array $mapping): array
    {
        $transaction = [];

        foreach ($mapping['mapping'] as $field => $config) {
            $columnIndex = $this->resolveColumnIndex($config['column']);
            $rawValue = $row[$columnIndex] ?? null;

            // Преобразуем значение по типу
            $transaction[$field] = match ($config['type']) {
                'date' => $this->parseDate($rawValue, $config['format'] ?? $this->dateFormat),
                'decimal' => $this->parseDecimal($rawValue),
                'string' => $this->parseString($rawValue),
                default => $rawValue,
            };
        }

        // Определяем тип операции и итоговую сумму
        $this->normalizeTransaction($transaction);

        // Генерируем external_id
        $transaction['external_id'] = $this->generateExternalId($transaction);

        return $transaction;
    }

    /**
     * Нормализовать транзакцию (определить тип и сумму)
     */
    /**
     * @param  array<string, mixed>  $transaction
     */
    protected function normalizeTransaction(array &$transaction): void
    {
        // Если есть отдельные поля для дебета и кредита
        if (isset($transaction['debit_amount']) || isset($transaction['credit_amount'])) {
            $debit = $this->toFloat($transaction['debit_amount'] ?? 0);
            $credit = $this->toFloat($transaction['credit_amount'] ?? 0);

            $transaction['type'] = $debit > 0 ? 'expense' : 'income';
            $transaction['amount'] = max($debit, $credit);

            // Удаляем временные поля
            unset($transaction['debit_amount'], $transaction['credit_amount']);
        }
        // Если есть одно поле amount
        elseif (isset($transaction['amount'])) {
            $amount = $this->toFloat($transaction['amount']);
            $transaction['type'] = $amount < 0 ? 'expense' : 'income';
            $transaction['amount'] = abs($amount);
        }

        // Тип платежа - безнал
        $transaction['payment_type'] = 'non_cash';
    }

    /**
     * Валидация транзакции
     */
    /**
     * @param  array<string, mixed>  $transaction
     * @param  StatementMapping  $mapping
     */
    protected function isValidTransaction(array $transaction, array $mapping): bool
    {
        // Проверяем обязательные поля из маппинга
        foreach ($mapping['mapping'] as $field => $config) {
            if (($config['required'] ?? false) && empty($transaction[$field])) {
                return false;
            }
        }

        // Проверяем базовые обязательные поля
        if (empty($transaction['date']) || empty($transaction['amount'])) {
            return false;
        }

        return true;
    }

    /**
     * Преобразовать индекс колонки в числовой индекс
     */
    protected function resolveColumnIndex(string|int $column): string
    {
        // Если уже число - возвращаем как есть
        if (is_numeric($column)) {
            return $this->columnIndexToLetter((int) $column);
        }

        // Если буква - возвращаем как есть
        return strtoupper($column);
    }

    /**
     * Преобразовать числовой индекс в букву колонки Excel
     */
    protected function columnIndexToLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr($index % 26 + 65).$letter;
            $index = intval($index / 26) - 1;
        }

        return $letter;
    }

    /**
     * Распарсить дату
     */
    protected function parseDate(mixed $value, ?string $format = null): ?string
    {
        if (empty($value) || ! is_scalar($value)) {
            return null;
        }

        $value = (string) $value;

        // Формат из интерфейса приходит своим кодом («auto», «d.m.Y»);
        // `auto` означает «определять по значению», поэтому формат снимается.
        if ($format !== null && array_key_exists($format, self::DATE_FORMATS)) {
            $format = self::DATE_FORMATS[$format];
        }

        // Excel хранит даты числом независимо от выбранного формата: если в ячейке
        // число, а шаблон настроен на текстовый формат, дату иначе потеряли бы.
        if ($format !== 'excel_date' && is_numeric($value) && (float) $value > 20000) {
            try {
                return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
            } catch (\Throwable) {
                // Не Excel-дата — разбираем дальше как обычное значение.
            }
        }

        // Excel хранит даты как числа
        if ($format === 'excel_date' && is_numeric($value)) {
            try {
                $date = Date::excelToDateTimeObject((float) $value);

                return $date->format('Y-m-d');
            } catch (\Throwable $e) {
                \Log::warning('Ошибка парсинга Excel даты', ['value' => $value, 'error' => $e->getMessage()]);

                return null;
            }
        }

        // Обычный формат даты
        if ($format) {
            $date = \DateTime::createFromFormat($format, $value);
            if ($date) {
                return $date->format('Y-m-d');
            }
        }

        // Попытка автоопределения
        $timestamp = strtotime($value);

        return $timestamp !== false ? date('Y-m-d', $timestamp) : null;
    }

    /**
     * Число из уже разобранного поля транзакции (как приведение `(float)`); нескалярное — ноль.
     */
    private function toFloat(mixed $value): float
    {
        return is_scalar($value) ? (float) $value : 0.0;
    }

    /**
     * Распарсить decimal
     */
    protected function parseDecimal(mixed $value): float
    {
        if (empty($value) || ! is_scalar($value)) {
            return 0.0;
        }

        $value = str_replace([' ', "\u{00A0}"], '', (string) $value);

        // При точечном разделителе запятая — разделитель разрядов: «1,234.56».
        // Раньше она безусловно превращалась в точку и сумма читалась как «1.234.56».
        $value = $this->decimalSeparator === 'dot'
            ? str_replace(',', '', $value)
            : str_replace(',', '.', $value);

        return (float) $value;
    }

    /**
     * Распарсить строку
     */
    protected function parseString(mixed $value): ?string
    {
        if (empty($value) || ! is_scalar($value)) {
            return null;
        }

        return trim((string) $value);
    }

    /**
     * Сгенерировать уникальный external_id
     */
    /**
     * @param  array<string, mixed>  $transaction
     */
    protected function generateExternalId(array $transaction): string
    {
        // Используем хеш от комбинации уникальных полей
        $uniqueString = implode('|', array_map(
            fn (string $field): string => is_scalar($transaction[$field] ?? null) ? (string) $transaction[$field] : '',
            ['date', 'amount', 'counterparty_account', 'description', 'doc_num']
        ));

        return md5($uniqueString);
    }
}
