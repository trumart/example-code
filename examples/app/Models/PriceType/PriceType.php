<?php

namespace App\Models\PriceType;

use App\Models\Action\Action;
use App\Models\PricingRule\PricingRule;
use App\Repositories\Traits\Filterable;
use Database\Factories\PriceType\PriceTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Типы цены
 */
class PriceType extends Model
{
    use Filterable;
    use HasFactory;
    use SoftDeletes;

    protected $table = 'price_types';

    protected $fillable = [
        'name',
        'description',
        'is_system',
        'is_purchase_price',
        'apply_rrp',
        'source_field',
        'channel',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_purchase_price' => 'boolean',
            'apply_rrp' => 'boolean',
        ];
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory(): PriceTypeFactory
    {
        return PriceTypeFactory::new();
    }

    /**
     * Акции, привязанные к типу цены
     *
     * @return BelongsToMany<Action, $this>
     */
    public function actions(): BelongsToMany
    {
        return $this->belongsToMany(Action::class, 'action_price_types', 'price_type_id', 'action_id')
            ->withTimestamps();
    }

    /**
     * Правила ценообразования, рассчитывающие этот тип цены
     *
     * @return BelongsToMany<PricingRule, $this>
     */
    public function pricingRules(): BelongsToMany
    {
        return $this->belongsToMany(PricingRule::class, 'pricing_rule_price_types', 'price_type_id', 'pricing_rule_id')
            ->withPivot('markup_percent')
            ->withTimestamps();
    }
}
