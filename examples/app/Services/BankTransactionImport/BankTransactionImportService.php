<?php

namespace App\Services\BankTransactionImport;

use App\Enums\Ledger\LedgerAccountKind;
use App\Jobs\Ledger\ProcessLedgerTopUpJob;
use App\Models\Finance\Finance;
use App\Models\Organization\OrganizationBankAccount;
use App\Repositories\Company\CompanyRepository;
use App\Repositories\Finance\FinanceRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BankTransactionImportService
{
    protected ?int $userId = null;

    public function __construct(
        protected FinanceRepository $financeRepository,
        protected CompanyRepository $companyRepository,
        protected BankOperationClassifier $classifier
    ) {}

    /**
     * @param  bool  $skipDuplicates  Найденную ранее операцию не обновлять, а пропускать.
     *                                Так работает переключатель «Пропускать дубликаты» в шаблоне
     *                                выписки: повторная загрузка того же файла не перезаписывает
     *                                уже разобранные операции.
     */
    public function import(array $transactions, OrganizationBankAccount $account, ?int $userId = null, bool $skipDuplicates = false): array
    {
        $this->userId = $userId;
        $imported = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        $this->classifier->refresh();

        foreach ($transactions as $transaction) {
            try {
                $status = DB::transaction(function () use ($transaction, $account, $skipDuplicates): string {
                    // Один счёт может одновременно загружаться планировщиком и вручную.
                    // Блокировка сериализует поиск дубля и создание исходной операции.
                    OrganizationBankAccount::query()->whereKey($account->id)->lockForUpdate()->first();
                    $financeData = $this->mapTransactionToFinance($transaction, $account);
                    $existing = $this->findExistingTransaction($transaction, $account);

                    if ($existing && ($skipDuplicates || $existing->is_distributed)) {
                        return 'skipped';
                    }

                    $classification = array_intersect_key($financeData, array_flip([
                        'finance_cat_id', 'report_store_id', 'finance_setting_id', 'entity_type', 'entity_id',
                    ]));
                    $shouldDistribute = BankOperationClassifier::shouldDistribute(
                        $classification['finance_setting_id'], $classification['finance_cat_id'],
                    );
                    $financeData = array_replace($financeData, [
                        'finance_cat_id' => config()->integer('system.finance_cats.bank_import'),
                        'report_store_id' => null,
                        'finance_setting_id' => null,
                        'entity_type' => null,
                        'entity_id' => null,
                    ]);

                    if ($existing) {
                        // Ручную классификацию оригинала сохраняем и в копии.
                        $classification = $this->keepManualClassification($existing, $classification);
                        $finance = $this->financeRepository->update($existing->id, $this->keepManualClassification($existing, $financeData));
                    } else {
                        $finance = $this->financeRepository->create($financeData);
                    }
                    if (! $finance instanceof Finance) {
                        throw new \RuntimeException('Ошибка сохранения банковской операции');
                    }

                    if ($shouldDistribute) {
                        $this->financeRepository->distributeClassification($finance, $classification);
                    }

                    if (! $existing && $this->isCounterpartyPayment($transaction, $account)) {
                        $this->dispatchWalletTopUp($financeData, $finance->id);
                    }

                    return $existing ? 'updated' : 'imported';
                });
                match ($status) {
                    'imported' => $imported++,
                    'updated' => $updated++,
                    default => $skipped++,
                };
            } catch (\Throwable $e) {
                $errors[] = $e->getMessage();
                Log::error('Bank transaction import error', [
                    'transaction' => $transaction,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return [
            'success' => empty($errors),
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => $errors,
        ];
    }

    /**
     * Статью и подразделение повторный импорт ставит, только пока операция не разнесена:
     * статья отличная от «Банк - операции» или заполненное подразделение могли быть
     * проставлены вручную. Переразнести такие операции по новым правилам можно
     * явно — кнопкой применения правил.
     *
     * @param  array<string, mixed>  $financeData
     * @return array<string, mixed>
     */
    protected function keepManualClassification(Finance $existing, array $financeData): array
    {
        if ($existing->finance_cat_id !== null && $existing->finance_cat_id !== config()->integer('system.finance_cats.bank_import')) {
            unset($financeData['finance_cat_id']);
        }

        if ($existing->report_store_id !== null) {
            unset($financeData['report_store_id']);
        }

        // Привязку к сущности правило ставит только на пустом месте — она могла
        // быть выставлена вручную или другим сервисом (оплаты эквайринга)
        if ($existing->entity_type !== null) {
            unset($financeData['entity_type'], $financeData['entity_id']);
        }

        // Ничего не переразнесли — отметку о правиле тоже не переписываем
        if (! array_key_exists('finance_cat_id', $financeData) && ! array_key_exists('report_store_id', $financeData)) {
            unset($financeData['finance_setting_id']);
        }

        return $financeData;
    }

    /**
     * Поступление — оплата от контрагента, которой можно пополнять его кошелёк.
     * Не являются ею: переводы между своими юрлицами, взнос наличных, возмещения
     * эквайринга и реестры онлайн-касс (иначе кошелёк «клиента» заводился у банка
     * и платёжных систем).
     *
     * @param  array<string, mixed>  $transaction
     */
    protected function isCounterpartyPayment(array $transaction, OrganizationBankAccount $account): bool
    {
        $operation = $this->classifierOperation($transaction, $account, null);

        return ! $this->classifier->isInternalTransfer($operation) && ! $this->classifier->isSettlement($operation);
    }

    /**
     * Поставить в очередь пополнение кошелька юрлица по разнесённому поступлению.
     * Только для income с сопоставленной компанией; идемпотентность — по
     * source + external_id (тот же ключ, что и дедуп финансовой операции).
     *
     * @param  array<string, mixed>  $financeData
     */
    protected function dispatchWalletTopUp(array $financeData, int $financeId): void
    {
        if (($financeData['type'] ?? null) !== 'income') {
            return;
        }

        $companyId = $financeData['company_id'] ?? null;
        $externalId = $financeData['external_id'] ?? null;
        $source = $financeData['source'] ?? null;

        if (empty($companyId) || ! is_numeric($companyId) || empty($externalId) || ! is_string($source)) {
            return;
        }

        $amountRaw = $financeData['amount'] ?? 0;
        $amountMinor = is_numeric($amountRaw) ? (int) round(((float) $amountRaw) * 100) : 0;
        if ($amountMinor <= 0) {
            return;
        }

        $externalIdStr = is_scalar($externalId) ? (string) $externalId : '';

        ProcessLedgerTopUpJob::dispatch(
            ownerType: 'company',
            ownerId: (int) $companyId,
            amountMinor: $amountMinor,
            idempotencyKey: 'bank_import:'.$source.':'.$externalIdStr,
            feeMinor: 0,
            sourceKind: LedgerAccountKind::BankClearing->value,
            sourceType: 'finance',
            sourceId: $financeId,
        )->afterCommit();
    }

    /**
     * Найти существующую транзакцию в базе
     *
     * @param  array<string, mixed>  $transaction
     */
    protected function findExistingTransaction(array $transaction, OrganizationBankAccount $account): ?Finance
    {
        $source = 'bank_import_'.$account->id;

        if (! empty($transaction['external_id'])) {
            $externalId = is_string($transaction['external_id']) ? $transaction['external_id'] : '';
            $existing = $this->financeRepository->findBySourceAndExternalId($source, $externalId);

            if ($existing) {
                return $existing;
            }
        }

        return empty($transaction['dedup_by_document']) ? null : $this->findExistingByDocument($transaction, $source);
    }

    /**
     * Запасной поиск по реквизитам документа — адаптер включает его флагом
     * `dedup_by_document`. У Т-Банка `operationId` операций, проведённых
     * с 22:00 до 03:00, может смениться, и банк советует опознавать их по дате
     * и номеру документа. Сумма, направление и ИНН контрагента добавлены,
     * потому что номер документа не уникален.
     *
     * @param  array<string, mixed>  $transaction
     */
    protected function findExistingByDocument(array $transaction, string $source): ?Finance
    {
        $docNum = is_scalar($transaction['doc_num'] ?? null) ? trim((string) $transaction['doc_num']) : '';
        $docDate = $this->documentDate($transaction);

        if ($docNum === '' || $docDate === null) {
            return null;
        }

        return $this->financeRepository->findBySourceAndDocument(
            $source,
            $docNum,
            $docDate,
            is_numeric($transaction['amount'] ?? null) ? (float) $transaction['amount'] : 0.0,
            is_string($transaction['type'] ?? null) ? $transaction['type'] : '',
            is_string($transaction['counterparty_inn'] ?? null) ? $transaction['counterparty_inn'] : null,
        );
    }

    /**
     * Дата документа `Y-m-d`: своя, если адаптер её прислал, иначе дата операции.
     *
     * @param  array<string, mixed>  $transaction
     */
    protected function documentDate(array $transaction): ?string
    {
        $raw = $transaction['doc_date'] ?? $transaction['date'] ?? null;
        $timestamp = is_string($raw) && $raw !== '' ? strtotime($raw) : false;

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    /**
     * Маппинг транзакции банка на финансовую операцию
     */
    protected function mapTransactionToFinance(array $transaction, OrganizationBankAccount $account): array
    {
        $source = 'bank_import_'.$account->id;

        // Автоматический поиск контрагента по ИНН — управляется настройкой счёта:
        // на счетах, где привязка к клиентам не нужна, она только мешает.
        $companyId = null;
        if ($account->importSettings()['match_by_inn'] && ! empty($transaction['counterparty_inn'])) {
            $companyId = $this->findCompanyByInn($transaction['counterparty_inn']);
        }

        // Статья и подразделение: свои юрлица → правила → ключевые слова → «Банк - операции»
        $classification = $this->classifier->classify($this->classifierOperation($transaction, $account, $companyId));

        return [
            'organization_id' => $account->organization_id,
            'type' => $transaction['type'], // income или expense
            'payment_type' => $transaction['payment_type'] ?? 'non_cash',
            'title' => $this->generateTitle($transaction),
            'description' => $transaction['description'] ?? '',
            'service_description' => $this->generateServiceDescription($transaction, $account),
            'finance_cat_id' => $classification['finance_cat_id'],
            'report_store_id' => $classification['report_store_id'],
            'finance_setting_id' => $classification['rule_id'],
            'entity_type' => $classification['entity_type'],
            'entity_id' => $classification['entity_id'],
            'bank_num' => $account->account_number,
            'bank_account_id' => $account->id,
            'company_id' => $companyId,
            'inn' => $transaction['counterparty_inn'] ?? null,
            'kpp' => $transaction['counterparty_kpp'] ?? null,
            'amount' => $transaction['amount'] ?? 0,
            'is_nds' => false,
            'user_id' => $this->userId ?? auth()->id() ?? 1,
            'is_view' => true,
            'doc_num' => $transaction['doc_num'] ?? null,
            'doc_date' => $this->documentDate($transaction),
            'source' => $source,
            'external_id' => $transaction['external_id'] ?? null,
            'date' => $transaction['date'] ? date('Y-m-d', strtotime($transaction['date'])) : now(),
            'user_approved' => true,
            'store_approved' => true,
        ];
    }

    /**
     * Операция в виде, который понимает классификатор.
     *
     * @param  array<string, mixed>  $transaction
     * @return array{type: string, description: string, counterparty_name: string|null, inn: string|null, company_id: int|null, organization_id: int|null, amount: float, bank_account_id: int|null, date: string|null}
     */
    protected function classifierOperation(array $transaction, OrganizationBankAccount $account, ?int $companyId): array
    {
        return [
            'type' => is_string($transaction['type'] ?? null) ? $transaction['type'] : '',
            'description' => is_string($transaction['description'] ?? null) ? $transaction['description'] : '',
            'counterparty_name' => is_string($transaction['counterparty_name'] ?? null) ? $transaction['counterparty_name'] : null,
            'inn' => is_scalar($transaction['counterparty_inn'] ?? null) ? (string) $transaction['counterparty_inn'] : null,
            'company_id' => $companyId,
            'organization_id' => $account->organization_id,
            'amount' => is_numeric($transaction['amount'] ?? null) ? (float) $transaction['amount'] : 0.0,
            'bank_account_id' => $account->id,
            'date' => is_string($transaction['date'] ?? null) && $transaction['date'] !== ''
                ? date('Y-m-d', (int) strtotime($transaction['date']))
                : null,
        ];
    }

    /**
     * Найти компанию по ИНН
     */
    protected function findCompanyByInn(string $inn): ?int
    {
        $company = $this->companyRepository->findByInn($inn);

        return $company?->id;
    }

    /**
     * Сгенерировать заголовок операции
     */
    protected function generateTitle(array $transaction): string
    {
        $type = $transaction['type'] === 'income' ? 'Поступление' : 'Списание';
        $counterparty = $transaction['counterparty_name'] ?? 'Неизвестный контрагент';

        return "{$type} от {$counterparty}";
    }

    /**
     * Сгенерировать служебное описание с метаданными
     */
    protected function generateServiceDescription(array $transaction, OrganizationBankAccount $account): string
    {
        $meta = [
            'external_id' => $transaction['external_id'] ?? null,
            'bank_account_id' => $account->id,
            'bank_name' => $account->bank_name,
            'counterparty_account' => $transaction['counterparty_account'] ?? null,
            'imported_at' => now()->toISOString(),
        ];

        return 'Автоматический импорт из банка. '.json_encode($meta, JSON_UNESCAPED_UNICODE);
    }
}
