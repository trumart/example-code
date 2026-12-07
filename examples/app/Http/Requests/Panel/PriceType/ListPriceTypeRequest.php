<?php

namespace App\Http\Requests\Panel\PriceType;

use Illuminate\Foundation\Http\FormRequest;

class ListPriceTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'id' => ['nullable', 'integer'],
            'name' => ['nullable', 'string'],
            'search' => ['nullable', 'string'],
            'page' => ['nullable', 'integer', 'min:1'],

            'per_page' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'exclude_purchase_prices' => ['nullable', 'boolean'],
        ];
    }
}
