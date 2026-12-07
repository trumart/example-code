<?php

namespace App\Http\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

interface FilterInterface
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder): void;
}
