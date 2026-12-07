<?php

namespace App\Http\Requests\Panel\PriceType;

use App\Http\Requests\BasePermissionRequest;

class ReorderPriceTypeRequest extends BasePermissionRequest
{
    protected string $section = 'price_types';

    public function rules(): array
    {
        return [
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'integer', 'exists:price_types,id'],
            'items.*.sort_order' => ['required', 'integer', 'min:0'],
        ];
    }
}
