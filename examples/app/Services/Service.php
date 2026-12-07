<?php

namespace App\Services;

use App\DTO\ServiceResult;

class Service
{
    public const CACHE_TIME = 60 * 10; // 10 мин

    protected function ok(mixed $data = null, string $message = 'OK', int $code = 200): ServiceResult
    {
        return ServiceResult::success($data, $message, $code);
    }

    protected function fail(string $message, int $code = 422, mixed $data = null): ServiceResult
    {
        return ServiceResult::error($message, $code, $data);
    }

    protected function notFound(string $message = 'Не найдено'): ServiceResult
    {
        return ServiceResult::error($message, 404);
    }

    /**
     * Сформировать список тегов кэша из имён сущностей.
     *
     * @return array<int, string>
     */
    protected function tagsFor(string ...$entities): array
    {
        return array_values(array_unique($entities));
    }
}
