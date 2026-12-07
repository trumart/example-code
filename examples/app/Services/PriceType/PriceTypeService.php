<?php

namespace App\Services\PriceType;

use App\DTO\ServiceResult;
use App\Models\PriceType\PriceType;
use App\Repositories\PriceType\PriceTypeRepository;
use App\Services\Service;
use App\Services\Traits\CacheTrait;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class PriceTypeService extends Service
{
    use CacheTrait;

    public const CACHE_TAG = 'price_types';

    public function __construct(
        private readonly PriceTypeRepository $priceTypeRepository
    ) {}

    /**
     * Список типов цены
     */
    public function index(array $filters = []): LengthAwarePaginator|Collection
    {
        $key = $this->makeCacheKey($filters);

        // Извлекаем per_page из filters
        $perPage = $filters['per_page'] ?? 30;

        if ($this->supportsTagging()) {
            $data = Cache::tags([self::CACHE_TAG])->remember($key, self::CACHE_TIME, fn () => $this->priceTypeRepository->index($filters, $perPage));
        } else {
            $data = Cache::remember($key, self::CACHE_TIME, fn () => $this->priceTypeRepository->index($filters, $perPage));
        }

        return $data;
    }

    /**
     * Тип цены
     */
    public function show(array $filters = []): ?PriceType
    {
        $key = $this->makeCacheKey($filters);

        if ($this->supportsTagging()) {
            $data = Cache::tags([self::CACHE_TAG])->remember($key, self::CACHE_TIME, fn () => $this->priceTypeRepository->show($filters));
        } else {
            $data = Cache::remember($key, self::CACHE_TIME, fn () => $this->priceTypeRepository->show($filters));
        }

        return $data;
    }

    /**
     * Создаем тип цены
     */
    public function store(array $data): ServiceResult
    {

        $priceType = $this->priceTypeRepository->create($data);

        return ! $priceType
            ? ServiceResult::error(message: __('messages.error.price_type_create_failed'))
            : ServiceResult::success($priceType);

    }

    /**
     * Редактируем тип цены
     */
    public function update(array $data): ServiceResult
    {

        $update = $this->priceTypeRepository->update($data['id'], $data);

        return ! $update
            ? ServiceResult::error(message: __('messages.error.something_went_wrong'))
            : ServiceResult::success($update);

    }

    /**
     * Удаляем тип цены
     */
    public function delete(int $id): ServiceResult
    {

        $deleted = $this->priceTypeRepository->delete($id);

        return ! $deleted
            ? ServiceResult::error(message: __('messages.error.price_type_delete_failed'))
            : ServiceResult::success(message: __('messages.success.price_type_deleted'));

    }

    /**
     * Обновить порядок сортировки типов цены
     */
    public function reorder(array $items): ServiceResult
    {
        $result = $this->priceTypeRepository->reorder($items);

        return ! $result
            ? ServiceResult::error(message: __('messages.error.something_went_wrong'))
            : ServiceResult::success(message: __('messages.success.price_type_reordered'));
    }

    /**
     * Найти тип цены по ID
     */
    public function find(int $id): ServiceResult
    {
        $priceType = $this->priceTypeRepository->find($id);

        return ! $priceType
            ? ServiceResult::error(message: __('messages.error.price_type_not_found'))
            : ServiceResult::success($priceType);
    }
}
