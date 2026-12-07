<?php

namespace App\Services\Finance;

use App\Models\Store\Store;
use App\Services\Service;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Выгрузка сверки эквайринга в Excel: те же строки, что видит финансист на экране,
 * плюс разбор расхождения — файл уходит в переписку с банком и бухгалтерией.
 */
class AcquiringReconciliationExportService extends Service
{
    /** @var list<string> */
    private const HEADERS = [
        'Дата продаж', 'Магазин', 'Юрлицо', 'Мерчант', 'Система', 'Смена',
        'Банк: продажи', 'Комиссия', 'Зачислено', 'Расхождение', 'Возраст, дн.', 'Статус', 'Разбор', 'Комментарий',
    ];

    /** @var array<string, string> */
    private const STATUS_LABELS = [
        'ok' => 'Сходится',
        'diff' => 'Сумма не совпадает',
        'fee' => 'Комиссия выше тарифа',
        'miss' => 'Нет возмещения',
        'wait' => 'Ждём возмещения',
        'orph' => 'Возмещение без продаж',
        'link' => 'Мерчант без магазина',
    ];

    /** @var array<string, string> */
    private const REASON_LABELS = [
        'next' => 'Придёт следующим реестром',
        'refund' => 'Возврат покупателю',
        'cb' => 'Чарджбэк или спор',
        'hold' => 'Удержание банка',
        'kassa' => 'Ошибка кассы или оплата вне ERP',
        'other' => 'Другая причина',
    ];

    public function __construct(
        private readonly AcquiringReconciliationService $reconciliationService,
    ) {}

    /**
     * @param  array{date_from: string, date_to: string, organization_id?: int|null, store_id?: int|null, store_ids?: list<int>|null}  $filters
     * @param  list<string>  $rowKeys  выгрузить только эти строки; пусто — весь отбор
     * @return string путь к файлу
     */
    public function export(array $filters, array $rowKeys = []): string
    {
        $report = $this->reconciliationService->reconcile($filters);

        $rows = $rowKeys === []
            ? $report['rows']
            : array_values(array_filter($report['rows'], fn (array $row): bool => in_array($row['row_key'], $rowKeys, true)));
        $stores = Store::query()->select(['id', 'title'])->pluck('title', 'id')->all();
        $organizations = array_column($report['accounts'], 'organization_short', 'organization_id');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Сверка эквайринга');

        $sheet->setCellValue('A1', 'Сверка эквайринга за период с '
            .Carbon::parse($filters['date_from'])->format('d.m.Y').' по '.Carbon::parse($filters['date_to'])->format('d.m.Y'));
        $sheet->mergeCells('A1:N1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->fromArray(self::HEADERS, null, 'A3');
        $sheet->getStyle('A3:N3')->getFont()->setBold(true);
        $sheet->getStyle('A3:N3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F1F2F7');
        $sheet->getStyle('A3:N3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);

        $row = 4;

        foreach ($rows as $line) {
            $sheet->fromArray([
                Carbon::parse($line['date'])->format('d.m.Y'),
                $line['store_id'] !== null ? ($stores[$line['store_id']] ?? '—') : '—',
                $line['organization_id'] !== null ? ($organizations[$line['organization_id']] ?? '—') : '—',
                $line['merchant'] ?? '—',
                $line['system_amount'],
                $line['shift_closing'],
                $line['bank_sales'],
                $line['bank_commission'],
                $line['bank_net'],
                $line['diff'],
                $line['age'],
                self::STATUS_LABELS[$line['status']],
                $line['resolution'] !== null ? (self::REASON_LABELS[$line['resolution']['reason']] ?? $line['resolution']['reason']) : '',
                $line['resolution']['comment'] ?? '',
            ], null, 'A'.$row);

            $row++;
        }

        $sheet->getStyle('E4:J'.max(4, $row - 1))->getNumberFormat()->setFormatCode('# ##0.00');

        foreach (range('A', 'N') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $directory = storage_path('app/exports');

        if (! file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        $filepath = $directory.'/acquiring-reconciliation-'.Carbon::now()->format('Y-m-d-His').'.xlsx';
        (new Xlsx($spreadsheet))->save($filepath);

        return $filepath;
    }
}
