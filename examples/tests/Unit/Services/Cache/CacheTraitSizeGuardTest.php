<?php

namespace Tests\Unit\Services\Cache;

use App\Services\Traits\CacheTrait;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Пороги записи в кэш: по числу элементов и по весу значения.
 *
 * Порог по элементам ловит «много строк», но пропускал «мало строк с тяжёлыми
 * связями»: страница из 19 корзин с моделями товаров и фото весила в Redis
 * 4.25 МБ и была самым крупным ключом на проде. Отсюда второй порог — по весу
 * сериализованного значения.
 */
class CacheTraitSizeGuardTest extends TestCase
{
    private object $subject;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->subject = new class
        {
            use CacheTrait;

            /** @param  \Closure(): mixed  $callback */
            public function remember(string $key, \Closure $callback, ?int $maxItems = null, ?int $maxBytes = null): mixed
            {
                return $this->safeRemember($key, 60, $callback, [], $maxItems, $maxBytes);
            }

            /** @param  \Closure(): mixed  $callback */
            public function rememberNonEmpty(string $key, \Closure $callback): mixed
            {
                return $this->safeRemember($key, 60, $callback, [], skipEmpty: true);
            }
        };
    }

    public function test_light_value_is_cached(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return ['a' => 1, 'b' => 2];
        };

        $this->assertSame(['a' => 1, 'b' => 2], $this->subject->remember('light', $callback));
        $this->assertSame(['a' => 1, 'b' => 2], $this->subject->remember('light', $callback));
        $this->assertSame(1, $calls, 'Лёгкое значение должно читаться из кэша со второго раза');
    }

    public function test_heavy_value_is_returned_but_not_cached(): void
    {
        Log::shouldReceive('channel')->with('error')->andReturnSelf();
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Пропущено кэширование слишком тяжёлого значения'
                && $context['key'] === 'heavy'
                && $context['bytes'] > 1048576);

        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            // Немного элементов, но каждый тяжёлый: порог по count не сработает.
            return array_fill(0, 20, str_repeat('x', 100_000));
        };

        $first = $this->subject->remember('heavy', $callback);

        $this->assertCount(20, $first, 'Данные возвращаются, несмотря на отказ от кэширования');
        $this->assertNull(Cache::get('heavy'));
        $this->assertSame(1, $calls);
    }

    public function test_heavy_value_is_cached_when_own_threshold_is_raised(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return array_fill(0, 20, str_repeat('x', 100_000));
        };

        $this->subject->remember('heavy-allowed', $callback, null, 8 * 1048576);
        $this->subject->remember('heavy-allowed', $callback, null, 8 * 1048576);

        $this->assertSame(1, $calls, 'С поднятым порогом значение обязано попасть в кэш');
    }

    public function test_long_string_is_weighed_too(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): string {
            $calls++;

            return str_repeat('y', 1048577);
        };

        $this->subject->remember('long-string', $callback);
        $this->subject->remember('long-string', $callback);

        $this->assertSame(2, $calls, 'Строка тяжелее порога в кэш не кладётся');
    }

    public function test_scalar_is_not_weighed(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): int {
            $calls++;

            return 42;
        };

        $this->assertSame(42, $this->subject->remember('scalar', $callback));
        $this->assertSame(42, $this->subject->remember('scalar', $callback));
        $this->assertSame(1, $calls);
    }

    public function test_item_count_threshold_still_applies(): void
    {
        Log::shouldReceive('channel')->with('error')->andReturnSelf();
        Log::shouldReceive('warning')
            ->twice()
            ->withArgs(fn (string $message, array $context): bool => $message === 'Пропущено кэширование слишком большой коллекции'
                && $context['count'] === 2001);

        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return array_fill(0, 2001, 1);
        };

        $this->subject->remember('many', $callback);
        $this->subject->remember('many', $callback);

        $this->assertSame(2, $calls, 'Порог по числу элементов должен работать по-прежнему');
    }

    public function test_empty_value_is_not_cached_when_skip_empty_requested(): void
    {
        // Пустая выдача блоков главной означает транзиентный сбой сборки —
        // залипнув в кэше, она погасила бы главную на весь TTL.
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return [];
        };

        $this->assertSame([], $this->subject->rememberNonEmpty('empty', $callback));
        $this->assertSame([], $this->subject->rememberNonEmpty('empty', $callback));
        $this->assertSame(2, $calls, 'Пустое значение не должно попадать в кэш');
    }

    public function test_non_empty_value_is_cached_when_skip_empty_requested(): void
    {
        $calls = 0;
        $callback = function () use (&$calls): array {
            $calls++;

            return ['x'];
        };

        $this->assertSame(['x'], $this->subject->rememberNonEmpty('filled', $callback));
        $this->assertSame(['x'], $this->subject->rememberNonEmpty('filled', $callback));
        $this->assertSame(1, $calls, 'Непустое значение должно читаться из кэша со второго раза');
    }
}
