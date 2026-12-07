<?php

namespace App\Services\BankTransactionImport;

use App\Models\FinanceSettings\FinanceSettings;
use App\Repositories\FinanceSettings\FinanceSettingsRepository;
use App\Repositories\Organization\OrganizationRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Разнесение банковской операции: статья и подразделение.
 *
 * Порядок:
 * 1. перевод между своими юрлицами или взнос наличных в банк → «Передача д/c»
 *    (это перемещение денег, а не доход/расход);
 * 2. первое подходящее правило из «Настроек финансовых операций» (finances_settings);
 * 3. ключевые слова назначения платежа (FinanceCategoryMapper) — если правило не дало статью;
 * 4. иначе статья импорта по умолчанию — «Банк - операции».
 *
 * @phpstan-type BankOperation array{
 *     type: string,
 *     description: string,
 *     counterparty_name: string|null,
 *     inn: string|null,
 *     company_id: int|null,
 *     organization_id: int|null,
 *     amount: float,
 *     bank_account_id?: int|null,
 *     date?: string|null
 * }
 * @phpstan-type Classification array{
 *     finance_cat_id: int,
 *     report_store_id: int|null,
 *     rule_id: int|null,
 *     entity_type: string|null,
 *     entity_id: int|null,
 *     reason: 'internal_transfer'|'rule'|'keyword'|'default'
 * }
 */
class BankOperationClassifier
{
    /**
     * Признаки взноса наличных через банкомат/кассу банка: деньги пришли из кассы
     * магазина, по кассе они уже проведены инкассацией.
     */
    private const CASH_DEPOSIT_MARKERS = [
        'приём ден. нал',
        'прием ден. нал',
        'взнос наличных',
        'внесение наличных',
    ];

    /**
     * Поступления от банков и платёжных систем, которые не являются оплатой контрагента:
     * возмещение эквайринга и реестры онлайн-касс (ЮKassa, PayMaster) — деньги покупателей
     * магазина; выдача кредита — деньги банка в долг.
     */
    private const SETTLEMENT_MARKERS = [
        'эквайринг за',
        '//реестр//',
        'выдача кредита',
    ];

    /** @var list<string>|null */
    private ?array $ownInns = null;

    /** @var Collection<int, FinanceSettings>|null */
    private ?Collection $rules = null;

    public function __construct(
        protected FinanceSettingsRepository $financeSettingsRepository,
        protected OrganizationRepository $organizationRepository,
        protected FinanceCategoryMapper $categoryMapper,
    ) {}

    /**
     * Перечитать правила и ИНН своих юрлиц. Вызывается в начале каждого прогона:
     * сервис живёт в воркере очереди дольше, чем правила остаются неизменными.
     */
    public function refresh(): void
    {
        $this->ownInns = $this->organizationRepository->ownInns();
        $this->rules = $this->financeSettingsRepository->activeRules();
    }

    /** Есть действие правила или целевая статья, отличная от банковской. */
    public static function shouldDistribute(?int $ruleId, int $categoryId): bool
    {
        return $ruleId !== null || $categoryId !== config()->integer('system.finance_cats.bank_import');
    }

    /**
     * @param  BankOperation  $operation
     * @return Classification
     */
    public function classify(array $operation, ?int $ruleId = null): array
    {
        if ($this->isInternalTransfer($operation)) {
            return [
                'finance_cat_id' => config()->integer('system.finance_cats.internal_transfer'),
                'report_store_id' => null,
                'rule_id' => null,
                'entity_type' => null,
                'entity_id' => null,
                'reason' => 'internal_transfer',
            ];
        }

        $rule = $this->findRule($operation, $ruleId);
        $ruleCategoryId = $rule?->finance_cat_id;

        if ($rule !== null && $ruleCategoryId !== null) {
            return [
                'finance_cat_id' => $ruleCategoryId,
                'report_store_id' => $rule->store_id,
                'rule_id' => $rule->id,
                'entity_type' => $rule->entity_type,
                'entity_id' => $rule->entity_id,
                'reason' => 'rule',
            ];
        }

        $keywordCategoryId = $this->categoryMapper->mapCategory(
            $operation['type'],
            $operation['description'],
            $operation['counterparty_name'],
        );

        return [
            'finance_cat_id' => $keywordCategoryId ?? config()->integer('system.finance_cats.bank_import'),
            'report_store_id' => $rule?->store_id,
            'rule_id' => $rule?->id,
            'entity_type' => $rule?->entity_type,
            'entity_id' => $rule?->entity_id,
            'reason' => $keywordCategoryId !== null ? 'keyword' : ($rule !== null ? 'rule' : 'default'),
        ];
    }

    /**
     * @param  BankOperation  $operation
     */
    public function isInternalTransfer(array $operation): bool
    {
        $inn = trim((string) $operation['inn']);

        if ($inn !== '' && in_array($inn, $this->ownInns(), true)) {
            return true;
        }

        if ($operation['type'] !== 'income') {
            return false;
        }

        $description = mb_strtolower($operation['description']);

        foreach (self::CASH_DEPOSIT_MARKERS as $marker) {
            if (str_contains($description, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Поступление от банка-эквайера или платёжной системы по продажам магазина либо выдача кредита.
     *
     * @param  BankOperation  $operation
     */
    public function isSettlement(array $operation): bool
    {
        if ($operation['type'] !== 'income') {
            return false;
        }

        $description = mb_strtolower($operation['description']);

        foreach (self::SETTLEMENT_MARKERS as $marker) {
            if (str_contains($description, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Первое подходящее правило в порядке приоритета.
     *
     * @param  BankOperation  $operation
     */
    public function findRule(array $operation, ?int $ruleId = null): ?FinanceSettings
    {
        foreach ($this->rules() as $rule) {
            if (($ruleId === null || $rule->id === $ruleId) && $this->ruleMatches($rule, $operation)) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Все заданные условия правила должны выполниться; пустое условие не проверяется.
     *
     * @param  BankOperation  $operation
     */
    public function ruleMatches(FinanceSettings $rule, array $operation): bool
    {
        if ($rule->company_id !== null && ! $this->companyMatches($rule, $operation)) {
            return false;
        }

        if ($rule->organization_id !== null && $rule->organization_id !== $operation['organization_id']) {
            return false;
        }

        if ($rule->operation_type !== null && $rule->operation_type !== '' && $rule->operation_type !== $operation['type']) {
            return false;
        }

        if ($rule->bank_account_id !== null && $rule->bank_account_id !== ($operation['bank_account_id'] ?? null)) {
            return false;
        }

        if (! $this->isEffective($rule, $operation)) {
            return false;
        }

        $matchText = trim((string) $rule->match_text);

        if ($matchText !== '' && ! $rule->matchMode()->matches($operation['description'], $matchText)) {
            return false;
        }

        if ($rule->amount_from !== null && $operation['amount'] < (float) $rule->amount_from) {
            return false;
        }

        return ! ($rule->amount_to !== null && $operation['amount'] > (float) $rule->amount_to);
    }

    /**
     * Правило действует на дату операции. Без даты (ручной предпросмотр) считаем
     * по сегодняшнему дню — так же, как правило сработает при следующем импорте.
     *
     * @param  BankOperation  $operation
     */
    private function isEffective(FinanceSettings $rule, array $operation): bool
    {
        if ($rule->active_from === null && $rule->active_to === null) {
            return true;
        }

        $date = $operation['date'] ?? null;

        return $rule->isEffectiveOn(is_string($date) && $date !== '' ? Carbon::parse($date) : null);
    }

    /**
     * Контрагент совпадает по ID компании, а если у операции его нет (сопоставление
     * по ИНН на счёте выключено) — по ИНН компании правила.
     *
     * @param  BankOperation  $operation
     */
    private function companyMatches(FinanceSettings $rule, array $operation): bool
    {
        if ($operation['company_id'] !== null && $operation['company_id'] === $rule->company_id) {
            return true;
        }

        $ruleInn = trim((string) $rule->company?->inn);

        return $ruleInn !== '' && $ruleInn === trim((string) $operation['inn']);
    }

    /**
     * @return list<string>
     */
    private function ownInns(): array
    {
        return $this->ownInns ??= $this->organizationRepository->ownInns();
    }

    /**
     * @return Collection<int, FinanceSettings>
     */
    private function rules(): Collection
    {
        return $this->rules ??= $this->financeSettingsRepository->activeRules();
    }
}
