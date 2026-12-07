<?php

namespace App\Jobs;

use App\Models\Bank\BankImportLog;
use App\Models\Organization\OrganizationBankAccount;
use App\Services\BankStatementImport\BankStatementExcelParser;
use App\Services\BankTransactionImport\BankTransactionImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BankStatementExcelImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 600; // 10 минут

    public int $tries = 3; // 3 попытки

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $accountId,
        public string $filePath,
        public ?string $presetName = null,
        public ?int $userId = null
    ) {
        $this->onQueue('imports');
    }

    /**
     * Execute the job.
     */
    public function handle(
        BankStatementExcelParser $parser,
        BankTransactionImportService $importService
    ): void {
        $startTime = now();
        $log = null;

        try {
            // Загружаем банковский счет
            $account = OrganizationBankAccount::findOrFail($this->accountId);

            // Создаем запись лога
            $log = BankImportLog::create([
                'bank_account_id' => $account->id,
                'date_from' => now()->subDays(30), // Примерный период
                'date_to' => now(),
                'status' => 'in_progress',
                'started_at' => $startTime,
            ]);

            // Получаем конфигурацию маппинга
            $mapping = $account->getExcelMapping($this->presetName);

            if (! $mapping) {
                throw new \Exception('Конфигурация маппинга не найдена. Настройте маппинг полей для этого счета.');
            }

            // Парсим Excel файл
            $transactions = $parser->parse($this->filePath, $mapping);

            if (empty($transactions)) {
                throw new \Exception('В файле не найдено ни одной транзакции');
            }

            // Импортируем транзакции
            $result = $importService->import(
                $transactions,
                $account,
                $this->userId,
                (bool) ($mapping['skip_duplicates'] ?? true)
            );

            // Обновляем лог
            $log->update([
                'status' => $result['success'] ? 'success' : 'error',
                'completed_at' => now(),
                'imported_count' => $result['imported'],
                'skipped_count' => $result['updated'],
                'error_count' => count($result['errors']),
                'errors' => $result['errors'],
                'message' => $this->generateMessage($result),
            ]);

            // Обновляем статус импорта в счете
            $account->update([
                'last_import_at' => now(),
                'last_import_status' => $result['success'] ? 'success' : 'error',
                'last_import_message' => $this->generateMessage($result),
                'last_import_count' => $result['imported'] + $result['updated'],
            ]);

            // Удаляем временный файл
            $this->deleteTemporaryFile();

            Log::info('Excel импорт завершен', [
                'account_id' => $account->id,
                'imported' => $result['imported'],
                'updated' => $result['updated'],
                'skipped' => $result['skipped'],
                'errors' => count($result['errors']),
            ]);
        } catch (\Throwable $e) {
            Log::error('Ошибка импорта из Excel', [
                'account_id' => $this->accountId,
                'file' => $this->filePath,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Обновляем лог с ошибкой
            if ($log) {
                $log->update([
                    'status' => 'error',
                    'completed_at' => now(),
                    'message' => 'Ошибка импорта: '.$e->getMessage(),
                    'errors' => [$e->getMessage()],
                ]);
            }

            // Удаляем временный файл
            $this->deleteTemporaryFile();

            throw $e;
        }
    }

    /**
     * Сгенерировать сообщение о результатах импорта
     */
    protected function generateMessage(array $result): string
    {
        $parts = [];

        if ($result['imported'] > 0) {
            $parts[] = "Импортировано: {$result['imported']}";
        }

        if ($result['updated'] > 0) {
            $parts[] = "Обновлено: {$result['updated']}";
        }

        if (($result['skipped'] ?? 0) > 0) {
            $parts[] = "Пропущено (распределены): {$result['skipped']}";
        }

        if (! empty($result['errors'])) {
            $parts[] = 'Ошибок: '.count($result['errors']);
        }

        return implode(', ', $parts);
    }

    /**
     * Удалить временный файл
     */
    protected function deleteTemporaryFile(): void
    {
        try {
            if (Storage::exists($this->filePath)) {
                Storage::delete($this->filePath);
            } elseif (file_exists($this->filePath)) {
                @unlink($this->filePath);
            }
        } catch (\Throwable $e) {
            Log::warning('Не удалось удалить временный файл', [
                'file' => $this->filePath,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Job BankStatementExcelImportJob failed', [
            'account_id' => $this->accountId,
            'file' => $this->filePath,
            'error' => $exception->getMessage(),
        ]);

        // Удаляем временный файл
        $this->deleteTemporaryFile();
    }
}
