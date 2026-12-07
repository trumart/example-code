<?php

namespace Tests\Unit\Services\BankStatementImport;

use App\Services\BankStatementImport\BankStatementExcelParser;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BankStatementExcelParserTest extends TestCase
{
    protected BankStatementExcelParser $parser;

    protected string $testFilePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new BankStatementExcelParser;

        // Создаем тестовый Excel файл
        $this->testFilePath = $this->createTestExcelFile();
    }

    protected function tearDown(): void
    {
        // Удаляем тестовый файл
        if (file_exists($this->testFilePath)) {
            @unlink($this->testFilePath);
        }

        parent::tearDown();
    }

    #[Test]
    public function it_can_parse_simple_excel_file(): void
    {
        $mapping = [
            'skip_rows' => ['first' => 1],
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'string', 'required' => true],
                'amount' => ['column' => 1, 'type' => 'decimal', 'required' => true],
                'description' => ['column' => 2, 'type' => 'string', 'required' => true],
                'counterparty_name' => ['column' => 3, 'type' => 'string', 'required' => true],
            ],
        ];

        $transactions = $this->parser->parse($this->testFilePath, $mapping);

        $this->assertIsArray($transactions);
        $this->assertCount(3, $transactions);

        // Проверяем первую транзакцию
        $firstTransaction = $transactions[0];
        $this->assertArrayHasKey('date', $firstTransaction);
        $this->assertArrayHasKey('amount', $firstTransaction);
        $this->assertArrayHasKey('type', $firstTransaction);
        $this->assertArrayHasKey('external_id', $firstTransaction);
    }

    #[Test]
    public function it_skips_first_row_when_configured(): void
    {
        $mapping = [
            'skip_rows' => ['first' => 1], // Пропускаем заголовок
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'string', 'required' => true],
                'amount' => ['column' => 1, 'type' => 'decimal', 'required' => true],
                'description' => ['column' => 2, 'type' => 'string', 'required' => true],
                'counterparty_name' => ['column' => 3, 'type' => 'string', 'required' => true],
            ],
        ];

        $transactions = $this->parser->parse($this->testFilePath, $mapping);

        // Первая строка (заголовок) должна быть пропущена
        $this->assertCount(3, $transactions);
        // Первая транзакция должна быть из второй строки файла
        $this->assertEquals('2025-12-01', $transactions[0]['date']);
    }

    #[Test]
    public function it_normalizes_transaction_type_correctly(): void
    {
        $mapping = [
            'skip_rows' => ['first' => 1],
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'string', 'required' => true],
                'debit_amount' => ['column' => 1, 'type' => 'decimal', 'required' => false],
                'credit_amount' => ['column' => 4, 'type' => 'decimal', 'required' => false],
                'description' => ['column' => 2, 'type' => 'string', 'required' => true],
                'counterparty_name' => ['column' => 3, 'type' => 'string', 'required' => true],
            ],
        ];

        $transactions = $this->parser->parse($this->testFilePath, $mapping);

        // Первая транзакция - расход (debit > 0)
        $this->assertEquals('expense', $transactions[0]['type']);
        $this->assertEquals(15000.00, $transactions[0]['amount']);
    }

    #[Test]
    public function it_generates_unique_external_id(): void
    {
        $mapping = [
            'skip_rows' => ['first' => 1],
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'string', 'required' => true],
                'amount' => ['column' => 1, 'type' => 'decimal', 'required' => true],
                'description' => ['column' => 2, 'type' => 'string', 'required' => true],
                'counterparty_name' => ['column' => 3, 'type' => 'string', 'required' => true],
            ],
        ];

        $transactions = $this->parser->parse($this->testFilePath, $mapping);

        // Проверяем, что external_id сгенерирован
        foreach ($transactions as $transaction) {
            $this->assertNotEmpty($transaction['external_id']);
            $this->assertIsString($transaction['external_id']);
            $this->assertEquals(32, strlen($transaction['external_id'])); // MD5 hash
        }

        // Проверяем, что external_id разные для разных транзакций
        $externalIds = array_column($transactions, 'external_id');
        $this->assertCount(3, array_unique($externalIds));
    }

    #[Test]
    public function it_validates_required_fields(): void
    {
        $mapping = [
            'skip_rows' => ['first' => 1],
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'string', 'required' => true],
                'amount' => ['column' => 99, 'type' => 'decimal', 'required' => true], // Несуществующая колонка
                'description' => ['column' => 2, 'type' => 'string', 'required' => true],
                'counterparty_name' => ['column' => 3, 'type' => 'string', 'required' => true],
            ],
        ];

        $transactions = $this->parser->parse($this->testFilePath, $mapping);

        // Транзакции без обязательного поля amount должны быть пропущены
        $this->assertCount(0, $transactions);
    }

    /**
     * Создать тестовый Excel файл
     */
    protected function createTestExcelFile(): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // Заголовок
        $sheet->setCellValue('A1', 'Дата');
        $sheet->setCellValue('B1', 'Сумма');
        $sheet->setCellValue('C1', 'Назначение');
        $sheet->setCellValue('D1', 'Контрагент');
        $sheet->setCellValue('E1', 'Кредит');

        // Данные
        $sheet->setCellValue('A2', '2025-12-01');
        $sheet->setCellValue('B2', '15000.00');
        $sheet->setCellValue('C2', 'Оплата поставщику');
        $sheet->setCellValue('D2', 'ООО Компания 1');
        $sheet->setCellValue('E2', '0');

        $sheet->setCellValue('A3', '2025-12-02');
        $sheet->setCellValue('B3', '25000.00');
        $sheet->setCellValue('C3', 'Оплата за товар');
        $sheet->setCellValue('D3', 'ООО Компания 2');
        $sheet->setCellValue('E3', '0');

        $sheet->setCellValue('A4', '2025-12-03');
        $sheet->setCellValue('B4', '10000.00');
        $sheet->setCellValue('C4', 'Оплата услуг');
        $sheet->setCellValue('D4', 'ИП Иванов');
        $sheet->setCellValue('E4', '0');

        $tempFile = storage_path('app/temp/test-excel-'.uniqid().'.xlsx');

        // Создаем директорию если не существует
        if (! is_dir(dirname($tempFile))) {
            mkdir(dirname($tempFile), 0755, true);
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFile);

        return $tempFile;
    }

    #[Test]
    public function it_throws_when_file_is_missing(): void
    {
        $this->expectExceptionMessage('Файл не найден');

        $this->parser->parse('/nonexistent/statement.xlsx', ['mapping' => []]);
    }

    #[Test]
    public function it_skips_summary_and_last_rows_and_reads_debit_credit_with_dot_separator(): void
    {
        $file = $this->makeFile([
            ['Дата', 'Дебет', 'Кредит', 'Назначение'],
            ['01.12.2025', '1,234.50', '', 'Оплата поставщику'],
            ['02.12.2025', '', '2,000.00', 'Поступление'],
            ['Итого', '', '', ''],
            ['03.12.2025', '10.00', '', 'Хвост выписки'],
        ]);

        $transactions = $this->parser->parse($file, [
            'skip_rows' => ['first' => 1, 'last' => 1],
            'decimal_separator' => 'dot',
            'date_format' => 'd.m.Y',
            'row_types' => ['summary' => ['condition' => 'column_empty', 'column_index' => 'd']],
            'mapping' => [
                'date' => ['column' => 'a', 'type' => 'date'],
                'debit_amount' => ['column' => 1, 'type' => 'decimal'],
                'credit_amount' => ['column' => 2, 'type' => 'decimal'],
                'description' => ['column' => 3, 'type' => 'string', 'required' => true],
            ],
        ]);

        @unlink($file);

        $this->assertCount(2, $transactions);
        $this->assertSame(['2025-12-01', 'expense', 1234.5], [$transactions[0]['date'], $transactions[0]['type'], $transactions[0]['amount']]);
        $this->assertSame(['2025-12-02', 'income', 2000.0], [$transactions[1]['date'], $transactions[1]['type'], $transactions[1]['amount']]);
        $this->assertSame('non_cash', $transactions[0]['payment_type']);
    }

    #[Test]
    public function it_parses_dates_in_supported_formats(): void
    {
        $file = $this->makeFile([
            [45992, '100', 'excel_date'],
            [45993, '100', 'serial_in_text_format'],
            ['2025-12-04 10:00', '100', 'auto'],
            ['не дата', '100', 'invalid'],
            ['', '100', 'empty'],
            [1e20, '100', 'huge_serial'],
        ]);

        $parse = fn (string $format): array => $this->parser->parse($file, [
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'date', 'format' => $format],
                'amount' => ['column' => 1, 'type' => 'decimal'],
                'description' => ['column' => 2, 'type' => 'string'],
                'raw' => ['column' => 2, 'type' => 'raw'],
            ],
        ]);

        $excel = $parse('excel_date');
        $text = $parse('d.m.Y');
        $auto = $parse('auto');

        @unlink($file);

        $this->assertSame('2025-12-01', $excel[0]['date']);
        $this->assertSame('2025-12-02', $text[1]['date']);
        $this->assertSame('2025-12-04', $auto[2]['date']);
        $this->assertCount(4, $auto, 'пустая и нераспознанная даты отбрасываются; огромное число strtotime всё же разбирает');
        $this->assertSame('auto', $auto[2]['raw']);
        $this->assertCount(3, $excel, 'пустая, нераспознанная и слишком большая Excel-дата отбрасываются; текстовая дата разбирается');
        $this->assertCount(4, $text);
    }

    #[Test]
    public function it_drops_rows_with_empty_required_field_and_logs_broken_rows(): void
    {
        $file = $this->makeFile([
            ['2025-12-01', '100', ''],
            ['2025-12-02', '200', 'Есть назначение'],
        ]);

        $valid = $this->parser->parse($file, [
            'mapping' => [
                'date' => ['column' => 0, 'type' => 'string'],
                'amount' => ['column' => 1, 'type' => 'decimal'],
                'description' => ['column' => 2, 'type' => 'string', 'required' => true],
            ],
        ]);

        \Illuminate\Support\Facades\Log::spy();
        $broken = $this->parser->parse($file, ['mapping' => ['date' => ['column' => 0]]]);

        @unlink($file);

        $this->assertCount(1, $valid);
        $this->assertSame('Есть назначение', $valid[0]['description']);
        $this->assertSame([], $broken);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->twice();
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function makeFile(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1', true);

        $file = storage_path('app/temp/test-excel-'.uniqid().'.xlsx');
        (new Xlsx($spreadsheet))->save($file);

        return $file;
    }
}
