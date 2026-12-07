<?php

namespace App\Http\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

abstract class AbstractFilter implements FilterInterface
{
    /** @var array<string, mixed> */
    private array $queryParams = [];

    /**
     * AbstractFilter constructor.
     *
     * @param  array<string, mixed>  $queryParams
     */
    public function __construct(array $queryParams)
    {
        $this->queryParams = $queryParams;
    }

    /**
     * @return array<string, callable>
     */
    abstract protected function getCallbacks(): array;

    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder): void
    {
        $this->before($builder);

        foreach ($this->getCallbacks() as $name => $callback) {
            if (array_key_exists($name, $this->queryParams)) {
                call_user_func($callback, $builder, $this->queryParams[$name]);
            }
        }
    }

    /**
     * @param  Builder<Model>  $builder
     */
    protected function before(Builder $builder): void {}

    /**
     * @param  mixed|null  $default
     * @return mixed|null
     */
    protected function getQueryParam(string $key, $default = null)
    {
        return $this->queryParams[$key] ?? $default;
    }

    /**
     * Экранирует спецсимволы LIKE/ILIKE в пользовательском вводе.
     *
     * Без этого `\` в конце строки роняет весь запрос
     * (SQLSTATE[22025] «LIKE pattern must not end with escape character»),
     * а `%` и `_` молча искажают выдачу.
     */
    protected function escapeLike(mixed $value): string
    {
        // Часть фильтров не проверяет тип: при `?search[]=x` конкатенация массива
        // раньше давала «Array» (и пустую выдачу). Пустая строка на её месте
        // превратила бы паттерн в «%%» и вернула бы весь список — сохраняем «Array».
        $string = match (true) {
            is_scalar($value) => (string) $value,
            $value === null => '',
            default => 'Array',
        };

        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $string);
    }

    /**
     * Собирает «мягкий» ILIKE-паттерн: каждый пробел во вводе становится `%`,
     * поэтому «матрас незав» находит «Матрасы с независимым пружинным блоком».
     *
     * Возвращает `null`, когда искать нечего (пустой ввод) — фильтр в этом
     * случае не должен добавлять условие, иначе `%%` вернёт весь справочник.
     */
    protected function fuzzyLikeParts(mixed $value): ?string
    {
        $parts = $this->likeTokens($value);

        return $parts === [] ? null : implode('%', $parts);
    }

    /**
     * Разбивает ввод на экранированные слова для пословного ILIKE.
     *
     * В отличие от `fuzzyLikeParts()` слова не склеиваются в один паттерн: каждое
     * ищется отдельным условием, и порядок ввода перестаёт иметь значение —
     * «защитный чехол» находит «Чехол защитный».
     *
     * @return array<int, string>
     */
    protected function likeTokens(mixed $value): array
    {
        $parts = preg_split('/\s+/u', trim($this->escapeLike($value)), -1, PREG_SPLIT_NO_EMPTY);

        return $parts === false ? [] : $parts;
    }

    /**
     * Собирает «мягкий» ILIKE-паттерн, в котором любой пробел и любое тире/дефис
     * во вводе становятся `%`: «стол-книжка 120» ищется как `%стол%книжка%120%`
     * и находит «Стол книжка — 120 см».
     *
     * Регистр не важен: паттерн рассчитан на `ILIKE`.
     * Возвращает `null`, когда искать нечего, — иначе `%%` вернул бы весь справочник.
     */
    protected function looseLikePattern(mixed $value): ?string
    {
        $parts = $this->looseLikeTokens($value);

        return $parts === [] ? null : '%'.implode('%', $parts).'%';
    }

    /**
     * Разбивает ввод на экранированные части по пробелам и тире/дефисам
     * (`-`, `–`, `—`, `−`), попутно экранируя спецсимволы LIKE.
     *
     * @return array<int, string>
     */
    protected function looseLikeTokens(mixed $value): array
    {
        $parts = preg_split(
            '/[\s\-\x{2010}-\x{2015}\x{2212}]+/u',
            trim($this->escapeLike($value)),
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        return $parts === false ? [] : $parts;
    }

    /**
     * @return AbstractFilter
     */
    protected function removeQueryParam(string ...$keys)
    {
        foreach ($keys as $key) {
            unset($this->queryParams[$key]);
        }

        return $this;
    }
}
