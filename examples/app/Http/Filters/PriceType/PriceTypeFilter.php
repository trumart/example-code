<?php

namespace App\Http\Filters\PriceType;

use App\Http\Filters\AbstractFilter;
use App\Models\PriceType\PriceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class PriceTypeFilter extends AbstractFilter
{
    public const ID = 'id';

    public const NAME = 'name';

    public const SEARCH = 'search';

    public const EXCLUDE_PURCHASE_PRICES = 'exclude_purchase_prices';

    protected function getCallbacks(): array
    {
        return [
            self::ID => [$this, 'id'],
            self::NAME => [$this, 'name'],
            self::SEARCH => [$this, 'search'],
            self::EXCLUDE_PURCHASE_PRICES => [$this, 'excludePurchasePrices'],
        ];
    }

    /** @param  Builder<PriceType>  $builder */
    public function id(Builder $builder, mixed $value): void
    {
        $builder->whereIn(self::ID, Arr::wrap($value));
    }

    /** @param  Builder<PriceType>  $builder */
    public function name(Builder $builder, mixed $value): void
    {
        $builder->where(self::NAME, $value);
    }

    /** @param  Builder<PriceType>  $builder */
    public function search(Builder $builder, mixed $value): void
    {
        if (! is_string($value)) {
            return;
        }

        $builder->where(function ($query) use ($value) {
            $query->where(self::NAME, 'ilike', '%'.$this->escapeLike($value).'%');
        });
    }

    /** @param  Builder<PriceType>  $builder */
    public function excludePurchasePrices(Builder $builder, mixed $value): void
    {
        if ($value) {
            $builder->where('is_purchase_price', false);
        }
    }
}
