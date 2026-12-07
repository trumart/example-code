<?php

namespace App\Repositories\Finance;

use App\Models\Finance\AcquiringMatch;
use App\Models\Finance\AcquiringResolution;

/**
 * Ручные решения по строкам сверки эквайринга: разбор расхождения и
 * сопоставление оплат с операциями банка.
 *
 * Строка сверки вычисляемая, поэтому обе записи адресуются её ключом
 * (`AcquiringReconciliationService::rowKey()`), а не идентификатором.
 */
class AcquiringResolutionRepository
{
    /**
     * Сохранить разбор строки: повторный разбор переписывает причину, а не плодит записи.
     *
     * @param  array{sales_date: string, store_id: int|null, organization_id: int|null, merchant: string|null, reason: string, comment: string|null, user_id: int|null}  $attributes
     */
    public function saveResolution(string $rowKey, array $attributes): AcquiringResolution
    {
        return AcquiringResolution::query()->updateOrCreate(['row_key' => $rowKey], $attributes);
    }

    /**
     * Снять разбор со строк. Возвращает число удалённых записей.
     *
     * @param  list<string>  $rowKeys
     */
    public function deleteResolutions(array $rowKeys): int
    {
        if ($rowKeys === []) {
            return 0;
        }

        $deleted = AcquiringResolution::query()->whereIn('row_key', $rowKeys)->delete();

        return is_int($deleted) ? $deleted : 0;
    }

    public function findMatch(string $rowKey): ?AcquiringMatch
    {
        return AcquiringMatch::query()->firstWhere('row_key', $rowKey);
    }

    /**
     * @param  array{sales_date: string, payment_ids: list<int>, finance_ids: list<int>, user_id: int|null}  $attributes
     */
    public function saveMatch(string $rowKey, array $attributes): AcquiringMatch
    {
        return AcquiringMatch::query()->updateOrCreate(['row_key' => $rowKey], $attributes);
    }

    public function deleteMatch(string $rowKey): void
    {
        AcquiringMatch::query()->where('row_key', $rowKey)->delete();
    }
}
