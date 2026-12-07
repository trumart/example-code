<?php

namespace App\Http\Requests\Panel\PriceType;

use App\Helpers\PermissionHelper;
use App\Http\Requests\BasePermissionRequest;

class UpdatePriceTypeRequest extends BasePermissionRequest
{
    protected string $section = 'price_types';

    protected string $action = PermissionHelper::EDIT;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_purchase_price' => ['boolean'],
            'apply_rrp' => ['boolean'],
        ];
    }
}
