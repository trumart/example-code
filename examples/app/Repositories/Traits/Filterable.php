<?php

namespace App\Repositories\Traits;

use App\Http\Filters\FilterInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait Filterable
{
    /**
     * Применить фильтр к запросу
     *
     * @template TFilterModel of Model
     *
     * @param  Builder<TFilterModel>  $builder  Построитель запросов Eloquent
     * @param  FilterInterface  $filter  Экземпляр фильтра для применения
     * @return Builder<TFilterModel> Построитель запросов с примененным фильтром
     */
    public function scopeFilter(Builder $builder, FilterInterface $filter): Builder
    {
        $filter->apply($builder);

        return $builder;
    }
}
