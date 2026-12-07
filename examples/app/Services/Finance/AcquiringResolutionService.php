<?php

namespace App\Services\Finance;

use App\DTO\ServiceResult;
use App\Repositories\Finance\AcquiringResolutionRepository;
use App\Services\Service;

/**
 * Разбор расхождений сверки эквайринга и ручное сопоставление оплат с операциями банка.
 *
 * Строка сверки вычисляемая, поэтому запись ведётся по её ключу
 * (`AcquiringReconciliationService::rowKey()`): повторный разбор той же строки
 * переписывает причину, а не плодит записи.
 *
 * @phpstan-type ResolutionRow array{date: string, store_id: int|null, organization_id: int|null, merchant: string|null}
 */
class AcquiringResolutionService extends Service
{
    public function __construct(
        private readonly AcquiringReconciliationService $reconciliationService,
        private readonly AcquiringResolutionRepository $resolutionRepository,
    ) {}

    /**
     * Сохранить разбор для набора строк.
     *
     * @param  list<ResolutionRow>  $rows
     */
    public function resolve(array $rows, string $reason, ?string $comment, ?int $userId): ServiceResult
    {
        if ($rows === []) {
            return $this->fail('Не переданы строки сверки.');
        }

        if ($reason === 'other' && trim((string) $comment) === '') {
            return $this->fail('Для причины «Другая» нужен комментарий.');
        }

        $saved = [];

        foreach ($rows as $row) {
            $saved[] = $this->resolutionRepository->saveResolution(
                $this->reconciliationService->rowKey($row['date'], $row['store_id'], $row['organization_id'], $row['merchant']),
                [
                    'sales_date' => $row['date'],
                    'store_id' => $row['store_id'],
                    'organization_id' => $row['organization_id'],
                    'merchant' => $row['merchant'],
                    'reason' => $reason,
                    'comment' => $comment,
                    'user_id' => $userId,
                ],
            )->row_key;
        }

        return $this->ok(['row_keys' => $saved], count($saved) === 1 ? 'Расхождение объяснено' : 'Объяснено строк: '.count($saved));
    }

    /**
     * Снять разбор со строк — этим же отменяется сохранение.
     *
     * @param  list<ResolutionRow>  $rows
     */
    public function unresolve(array $rows): ServiceResult
    {
        $keys = array_map(
            fn (array $row): string => $this->reconciliationService->rowKey($row['date'], $row['store_id'], $row['organization_id'], $row['merchant']),
            $rows,
        );

        $deleted = $this->resolutionRepository->deleteResolutions($keys);

        return $this->ok(['deleted' => $deleted], 'Разбор снят');
    }

    /**
     * Сохранить ручное сопоставление оплат и операций банка внутри строки.
     *
     * @param  ResolutionRow  $row
     * @param  list<int>  $paymentIds
     * @param  list<int>  $financeIds
     */
    public function match(array $row, array $paymentIds, array $financeIds, ?int $userId): ServiceResult
    {
        if ($paymentIds === [] || $financeIds === []) {
            return $this->fail('Выберите оплаты и операции банка с обеих сторон.');
        }

        $key = $this->reconciliationService->rowKey($row['date'], $row['store_id'], $row['organization_id'], $row['merchant']);
        $existing = $this->resolutionRepository->findMatch($key);

        $match = $this->resolutionRepository->saveMatch(
            $key,
            [
                'sales_date' => $row['date'],
                'payment_ids' => array_values(array_unique([...($existing->payment_ids ?? []), ...$paymentIds])),
                'finance_ids' => array_values(array_unique([...($existing->finance_ids ?? []), ...$financeIds])),
                'user_id' => $userId,
            ],
        );

        return $this->ok(
            ['payment_ids' => $match->payment_ids, 'finance_ids' => $match->finance_ids],
            'Сопоставлено: '.count($paymentIds).' оплат ↔ '.count($financeIds).' операций',
        );
    }

    /**
     * Сбросить сопоставление строки.
     *
     * @param  ResolutionRow  $row
     */
    public function unmatch(array $row): ServiceResult
    {
        $key = $this->reconciliationService->rowKey($row['date'], $row['store_id'], $row['organization_id'], $row['merchant']);

        $this->resolutionRepository->deleteMatch($key);

        return $this->ok(null, 'Сопоставление сброшено');
    }
}
