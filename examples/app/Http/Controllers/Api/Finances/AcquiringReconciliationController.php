<?php

namespace App\Http\Controllers\Api\Finances;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\Finance\AcquiringMatchRequest;
use App\Http\Requests\Panel\Finance\AcquiringReconciliationRequest;
use App\Http\Requests\Panel\Finance\AcquiringResolutionRequest;
use App\Http\Requests\Panel\Finance\AcquiringRowRequest;
use App\Http\Requests\Panel\Finance\AcquiringRuleDeleteRequest;
use App\Http\Requests\Panel\Finance\AcquiringRuleRequest;
use App\Services\Finance\AcquiringReconciliationExportService;
use App\Services\Finance\AcquiringReconciliationService;
use App\Services\Finance\AcquiringResolutionService;
use App\Services\Finance\AcquiringRulesService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AcquiringReconciliationController extends Controller
{
    public function __construct(
        private readonly AcquiringReconciliationService $acquiringReconciliationService,
        private readonly AcquiringResolutionService $acquiringResolutionService,
        private readonly AcquiringRulesService $acquiringRulesService,
        private readonly AcquiringReconciliationExportService $acquiringReconciliationExportService,
    ) {}

    /**
     * Сверка эквайринга: продажи картой в системе, смена и возмещение банка
     */
    public function index(AcquiringReconciliationRequest $request): JsonResponse
    {
        return response()->apiSuccess($this->acquiringReconciliationService->reconcile($request->filters()));
    }

    /**
     * Разбор строки: оплаты картой этого дня и операции банка по ним
     */
    public function row(AcquiringRowRequest $request): JsonResponse
    {
        return response()->apiSuccess($this->acquiringReconciliationService->rowDetails($request->row()));
    }

    /**
     * Объяснить расхождение по набору строк
     */
    public function storeResolution(AcquiringResolutionRequest $request): JsonResponse
    {
        $result = $this->acquiringResolutionService->resolve(
            $request->rows(),
            $request->string('reason')->toString(),
            $request->filled('comment') ? $request->string('comment')->toString() : null,
            $request->user()?->id,
        );

        return $result->success
            ? response()->apiSuccess($result->data, $result->message)
            : response()->apiError((string) $result->message, 422);
    }

    /**
     * Снять разбор — этим же отменяется сохранение
     */
    public function destroyResolution(AcquiringResolutionRequest $request): JsonResponse
    {
        $result = $this->acquiringResolutionService->unresolve($request->rows());

        return response()->apiSuccess($result->data, $result->message);
    }

    /**
     * Сохранить ручное сопоставление оплат с операциями банка
     */
    public function storeMatch(AcquiringMatchRequest $request): JsonResponse
    {
        $result = $this->acquiringResolutionService->match(
            $request->row(),
            $request->paymentIds(),
            $request->financeIds(),
            $request->user()?->id,
        );

        return $result->success
            ? response()->apiSuccess($result->data, $result->message)
            : response()->apiError((string) $result->message, 422);
    }

    /**
     * Сбросить сопоставление строки
     */
    public function destroyMatch(AcquiringMatchRequest $request): JsonResponse
    {
        $result = $this->acquiringResolutionService->unmatch($request->row());

        return response()->apiSuccess($result->data, $result->message);
    }

    /**
     * Правила привязки «мерчант → магазин» и мерчанты, которым правила не хватает
     */
    public function rules(AcquiringReconciliationRequest $request): JsonResponse
    {
        $filters = $request->filters();

        return response()->apiSuccess($this->acquiringRulesService->overview($filters['date_from'], $filters['date_to']));
    }

    /**
     * Привязать мерчанта к магазину
     */
    public function storeRule(AcquiringRuleRequest $request): JsonResponse
    {
        $result = $this->acquiringRulesService->link(
            $request->string('merchant')->toString(),
            $request->integer('store_id'),
            $request->filled('organization_id') ? $request->integer('organization_id') : null,
        );

        return $result->success
            ? response()->apiSuccess($result->data, $result->message)
            : response()->apiError((string) $result->message, 422);
    }

    /**
     * Удалить правило привязки
     */
    public function destroyRule(AcquiringRuleDeleteRequest $request, int $id): JsonResponse
    {
        $result = $this->acquiringRulesService->unlink($id);

        return $result->success
            ? response()->apiSuccess($result->data, $result->message)
            : response()->apiError((string) $result->message, $result->code);
    }

    /**
     * Выгрузить сверку в Excel
     */
    public function export(AcquiringReconciliationRequest $request): BinaryFileResponse
    {
        $filepath = $this->acquiringReconciliationExportService->export($request->filters(), $request->rowKeys());

        return response()->download($filepath, basename($filepath), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }
}
