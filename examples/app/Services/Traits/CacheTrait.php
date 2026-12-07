<?php

namespace App\Services\Traits;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

trait CacheTrait
{
    /**
     * Максимальное число элементов коллекции, которое допустимо класть в кэш.
     * Сериализация коллекции целой крупной таблицы с отношениями способна
     * выесть весь memory_limit при записи в Redis (фатал в RedisStore::pack —
     * «Allowed memory size exhausted»). Такие выборки не кэшируем.
     */
    private const MAX_CACHEABLE_ITEMS = 2000;

    /**
     * Максимальный вес сериализованного значения, которое допустимо класть в кэш.
     * Порог по числу элементов ловит «много строк», но не «мало строк с тяжёлыми
     * связями»: страница из 19 корзин с `items.item.primaryPhoto` весила в Redis
     * 4.25 МБ и проходила MAX_CACHEABLE_ITEMS без единого возражения
     * (замер на проде 21.08.2026). Строки взвешиваются напрямую, массивы и объекты —
     * через `serialize()`; числа, флаги и null не взвешиваем — весить нечего.
     */
    private const MAX_CACHEABLE_BYTES = 1048576;

    /**
     * @param  array<array-key, mixed>  $inp
     */
    public function makeCacheKey(array $inp): string
    {
        // нормализуем массив, чтобы порядок ключей не влиял на md5
        ksort($inp);

        // формируем ключ (читаемая часть + md5)
        return md5((string) json_encode($inp, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Проверяет, поддерживает ли драйвер кеша тегирование
     */
    protected function supportsTagging(): bool
    {
        $store = Cache::getStore();

        return method_exists($store, 'tags');
    }

    /**
     * Безопасное кэширование с graceful degradation.
     * При ошибке Redis (OOM и др.) выполняет callback без кэширования.
     *
     * @template TCacheValue
     *
     * @param  string  $key  Ключ кэша
     * @param  int  $ttl  Время жизни в секундах
     * @param  \Closure(): TCacheValue  $callback  Функция для получения данных
     * @param  array<int, string>  $tags  Теги кэша (используются если драйвер поддерживает)
     * @param  int|null  $maxItems  Свой порог размера коллекции; null — общий MAX_CACHEABLE_ITEMS.
     *                              Поднимать его допустимо только для плоских массивов скаляров:
     *                              порог защищает от сериализации моделей со связями, а не от числа строк.
     * @param  int|null  $maxBytes  Свой порог веса сериализованного значения; null — общий
     *                              MAX_CACHEABLE_BYTES. Поднимать так же осознанно, как и $maxItems.
     * @param  bool  $skipEmpty  Не класть в кэш пустой результат (пустой массив/коллекция).
     *                           Нужно там, где пустая выдача означает транзиентный сбой и
     *                           залипла бы на весь TTL (блоки главной витрины).
     * @return TCacheValue
     */
    protected function safeRemember(string $key, int $ttl, \Closure $callback, array $tags = [], ?int $maxItems = null, ?int $maxBytes = null, bool $skipEmpty = false): mixed
    {
        $repository = (! empty($tags) && $this->supportsTagging())
            ? Cache::tags($tags)
            : Cache::store();

        try {
            $sentinel = new \stdClass;
            $cached = $repository->get($key, $sentinel);

            if ($cached !== $sentinel) {
                return $cached;
            }
        } catch (\RedisException $e) {
            Log::channel('error')->warning('Cache unavailable, falling back to direct query', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);

            return $callback();
        }

        $value = $callback();

        // Пустую выдачу по требованию вызывающего не кэшируем: транзиентный сбой
        // иначе залипнет на весь TTL.
        if ($skipEmpty && is_countable($value) && count($value) === 0) {
            return $value;
        }

        // Не кладём в кэш аномально большие коллекции: их сериализация при записи
        // в Redis может обрушить процесс по памяти. Данные всё равно возвращаем.
        if (is_countable($value) && count($value) > ($maxItems ?? self::MAX_CACHEABLE_ITEMS)) {
            Log::channel('error')->warning('Пропущено кэширование слишком большой коллекции', [
                'key' => $key,
                'count' => count($value),
            ]);

            return $value;
        }

        // Тяжёлое значение не пускаем в кэш даже при небольшом числе элементов:
        // модели со связями раздувают ключ до мегабайт (см. MAX_CACHEABLE_BYTES).
        $bytes = match (true) {
            is_string($value) => strlen($value),
            is_array($value), is_object($value) => strlen(serialize($value)),
            default => 0,
        };

        if ($bytes > ($maxBytes ?? self::MAX_CACHEABLE_BYTES)) {
            Log::channel('error')->warning('Пропущено кэширование слишком тяжёлого значения', [
                'key' => $key,
                'bytes' => $bytes,
            ]);

            return $value;
        }

        try {
            $repository->put($key, $value, $ttl);
        } catch (\RedisException $e) {
            Log::channel('error')->warning('Cache write failed, returning fresh data', [
                'key' => $key,
                'error' => $e->getMessage(),
            ]);
        }

        return $value;
    }

    /**
     * Кэширование списков: полные (безлимитные) выборки не кэшируем.
     *
     * Полный список крупной таблицы с отношениями (perPage 0/null) при
     * сериализации в Redis способен исчерпать memory_limit. Такие выборки
     * считаем напрямую, а кэшируем только ограниченные (пагинированные).
     *
     * @template TCacheValue
     *
     * @param  \Closure(): TCacheValue  $callback
     * @param  array<int, string>  $tags
     * @return TCacheValue
     */
    protected function rememberPaginated(string $key, int $ttl, \Closure $callback, ?int $perPage, array $tags = []): mixed
    {
        if ($perPage === null || $perPage === 0) {
            return $callback();
        }

        return $this->safeRemember($key, $ttl, $callback, $tags);
    }
}
