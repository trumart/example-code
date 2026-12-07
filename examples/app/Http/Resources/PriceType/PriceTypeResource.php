<?php

namespace App\Http\Resources\PriceType;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin \App\Models\PriceType\PriceType */
class PriceTypeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'is_system' => $this->is_system,
            'is_purchase_price' => $this->is_purchase_price,
            'apply_rrp' => $this->apply_rrp,
            'source_field' => $this->source_field,
            'sort_order' => $this->sort_order,

            'created_at' => Carbon::parse($this->created_at)->toDateTimeString(),
            'updated_at' => Carbon::parse($this->updated_at)->toDateTimeString(),
            'date_insert' => Carbon::parse($this->created_at)->translatedFormat('j F Y H:i'),
            'date_update' => Carbon::parse($this->updated_at)->translatedFormat('j F Y H:i'),
        ];
    }
}
