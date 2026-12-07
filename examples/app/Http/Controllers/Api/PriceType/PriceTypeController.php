<?php

namespace App\Http\Controllers\Api\PriceType;

use App\Http\Controllers\Controller;
use App\Http\Requests\Panel\PriceType\ListPriceTypeRequest;
use App\Http\Requests\Panel\PriceType\ReorderPriceTypeRequest;
use App\Http\Requests\Panel\PriceType\StorePriceTypeRequest;
use App\Http\Requests\Panel\PriceType\UpdatePriceTypeRequest;
use App\Http\Resources\PriceType\PriceTypeResource;
use App\Services\PriceType\PriceTypeService;

class PriceTypeController extends Controller
{
    public function __construct(
        protected PriceTypeService $priceTypeService
    ) {}

    /** Список типов цены */
    public function index(ListPriceTypeRequest $request): \Illuminate\Http\JsonResponse
    {
        $filters = $request->validated();

        if (! $request->user()->can('view_purchase_prices')) {
            $filters['exclude_purchase_prices'] = true;
        }

        $data = $this->priceTypeService->index($filters);

        return response()->apiSuccess(PriceTypeResource::collection($data));
    }

    /** Данные по типу цены */
    public function show(int $id): \Illuminate\Http\JsonResponse
    {
        $data = $this->priceTypeService->show(['id' => $id]);

        if (! $data) {
            return response()->apiError(__('messages.error.price_type_not_found'), 404);
        }

        $this->authorize('view', $data);

        if ($data->is_purchase_price && ! request()->user()->can('view_purchase_prices')) {
            return response()->apiError(__('messages.error.price_type_not_found'), 404);
        }

        return response()->apiSuccess(new PriceTypeResource($data));
    }

    /** Создание типа цены */
    public function store(StorePriceTypeRequest $request): \Illuminate\Http\JsonResponse
    {
        $data = $this->priceTypeService->store($request->validated());

        return ! $data->success
            ? response()->apiError($data->message, 422)
            : response()->apiSuccess(new PriceTypeResource($data->data), __('messages.success.price_type_created'));
    }

    /** Редактирование типа цены */
    public function update(UpdatePriceTypeRequest $request, int $id): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validated();
        $validated['id'] = $id;

        $data = $this->priceTypeService->update($validated);

        return ! $data->success
            ? response()->apiError($data->message, 422)
            : response()->apiSuccess(new PriceTypeResource($data->data), __('messages.success.price_type_updated'));
    }

    /** Изменение порядка типов цены */
    public function reorder(ReorderPriceTypeRequest $request): \Illuminate\Http\JsonResponse
    {
        $data = $this->priceTypeService->reorder($request->validated()['items']);

        return ! $data->success
            ? response()->apiError($data->message, 422)
            : response()->apiSuccess(null, $data->message);
    }

    /** Удаление типа цены */
    public function destroy(int $id): \Illuminate\Http\JsonResponse
    {
        $priceType = $this->priceTypeService->show(['id' => $id]);

        if (! $priceType) {
            return response()->apiError(__('messages.error.price_type_not_found'), 404);
        }

        $this->authorize('delete', $priceType);

        if ($priceType->is_system) {
            return response()->apiError(__('messages.error.cannot_delete_system_price_type'), 403);
        }

        $data = $this->priceTypeService->delete($id);

        return ! $data->success
            ? response()->apiError($data->message, 422)
            : response()->apiSuccess(null, $data->message);
    }
}
