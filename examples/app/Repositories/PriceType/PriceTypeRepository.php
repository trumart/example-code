<?php

namespace App\Repositories\PriceType;

use App\Http\Filters\PriceType\PriceTypeFilter;
use App\Models\PriceType\PriceType;
use App\Repositories\Traits\Filterable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PriceTypeRepository
{
    use Filterable;

    /**
     * Получить типы цены
     *
     * @param  array<string, mixed>  $filters  Фильтры для выборки типов цены
     * @param  int|null  $perPage  Количество элементов на странице (null или 0 для получения всех)
     * @return LengthAwarePaginator|Collection Пагинированный результат или коллекция типов цены
     */
    public function index(array $filters, ?int $perPage = 30): LengthAwarePaginator|Collection
    {
        $filter = new PriceTypeFilter($filters);

        $query = PriceType::query()
            ->filter($filter)
            ->orderBy('sort_order')
            ->orderBy('id');

        return match (true) {
            $perPage === null || $perPage === 0 => $query->get(),
            default => $query->paginate($perPage)->withQueryString(),
        };
    }

    /**
     * Получить тип цены
     *
     * @param  array<string, mixed>  $filters  Фильтры для поиска типа цены
     * @return PriceType|null Найденный тип цены или null
     */
    public function show(array $filters): ?PriceType
    {
        $filter = new PriceTypeFilter($filters);

        return PriceType::query()
            ->filter($filter)
            ->first();
    }

    /**
     * Создать новый тип цены
     *
     * @param  array  $data  Данные для создания типа цены
     * @return PriceType|bool Созданный тип цены или false в случае ошибки
     */
    public function create(array $data): PriceType|bool
    {
        try {

            return PriceType::create($data);

        } catch (\Throwable $e) {
            Log::channel('error')->error('Ошибка при создании типа цены', [
                'exception' => $e,
                'input' => $data,
            ]);

            return false;
        }
    }

    /**
     * Обновить тип цены
     *
     * @param  int  $id  ID типа цены
     * @param  array<string, mixed>  $data  Данные для обновления
     * @return PriceType|bool Обновленный тип цены или false в случае ошибки
     */
    public function update(int $id, array $data): bool|PriceType
    {
        $priceType = $this->find($id);

        if (! $priceType) {
            return false;
        }

        $update = $priceType->update($data);

        if (! $update) {
            return false;
        }

        return $priceType;
    }

    /**
     * Удалить тип цены
     *
     * @param  int  $id  ID типа цены
     * @return bool Успешность удаления
     */
    public function delete(int $id): bool
    {
        $priceType = $this->find($id);

        if (! $priceType) {
            return false;
        }

        return $priceType->delete();
    }

    /**
     * Найти тип цены по ID
     *
     * @param  int  $id  ID типа цены
     * @return PriceType|null Найденный тип цены или null
     */
    public function find(int $id): ?PriceType
    {
        return PriceType::find($id);
    }

    /**
     * ID типов цен, которым подставляется РРЦ
     *
     * @param  array<int, int>  $priceTypeIds  ID типов цен для проверки
     * @return array<int, int> ID типов цен с включённым apply_rrp
     */
    public function applyRrpIds(array $priceTypeIds): array
    {
        if ($priceTypeIds === []) {
            return [];
        }

        $ids = [];

        foreach (PriceType::query()->whereIn('id', $priceTypeIds)->where('apply_rrp', true)->pluck('id') as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /**
     * Обновить порядок сортировки типов цены
     *
     * @param  array  $items  Массив с id и sort_order
     * @return bool Успешность операции
     */
    public function reorder(array $items): bool
    {
        try {
            foreach ($items as $item) {
                PriceType::where('id', $item['id'])
                    ->update(['sort_order' => $item['sort_order']]);
            }

            // Очищаем кэш вручную, т.к. Query Builder не вызывает Observer
            Cache::tags(['price_types'])->flush();

            return true;
        } catch (\Throwable $e) {
            Log::channel('error')->error('Ошибка при изменении порядка типов цены', [
                'exception' => $e,
                'input' => $items,
            ]);

            return false;
        }
    }
}
