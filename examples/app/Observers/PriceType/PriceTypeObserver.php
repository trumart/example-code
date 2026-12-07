<?php

namespace App\Observers\PriceType;

use App\Models\PriceType\PriceType;
use App\Observers\BaseActivityObserver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class PriceTypeObserver extends BaseActivityObserver
{
    public const CACHE_TAG = 'price_types';

    public const CACHE_TAG_PRICING_RULES = 'pricing_rules';

    public const CACHE_TAG_ITEMS = 'items';

    /**
     * Handle the PriceType "created" event.
     */
    public function created(Model $model): void
    {
        /** @var PriceType $model */
        Log::info('PriceType created', [
            'id' => $model->id,
            'name' => $model->name,
            'user_id' => auth()->id(),
        ]);

        $this->clearCache();
        parent::created($model);
    }

    /**
     * Handle the PriceType "updated" event.
     */
    public function updated(Model $model): void
    {
        /** @var PriceType $model */
        Log::info('PriceType updated', [
            'id' => $model->id,
            'name' => $model->name,
            'changes' => $model->getChanges(),
            'user_id' => auth()->id(),
        ]);

        $this->clearCache();
        parent::updated($model);
    }

    /**
     * Handle the PriceType "deleted" event.
     */
    public function deleted(Model $model): void
    {
        /** @var PriceType $model */
        Log::info('PriceType deleted', [
            'id' => $model->id,
            'name' => $model->name,
            'user_id' => auth()->id(),
        ]);

        $this->clearCache();
        parent::deleted($model);
    }

    /**
     * Handle the PriceType "restored" event.
     */
    public function restored(Model $model): void
    {
        /** @var PriceType $model */
        Log::info('PriceType restored', [
            'id' => $model->id,
            'name' => $model->name,
            'user_id' => auth()->id(),
        ]);

        $this->clearCache();
        parent::restored($model);
    }

    /**
     * Handle the PriceType "force deleted" event.
     */
    public function forceDeleted(Model $model): void
    {
        /** @var PriceType $model */
        Log::info('PriceType force deleted', [
            'id' => $model->id,
            'name' => $model->name,
            'user_id' => auth()->id(),
        ]);

        $this->clearCache();
    }

    /**
     * Очистка кэша типов цены
     */
    private function clearCache(): void
    {
        try {
            if (Cache::supportsTags()) {
                Cache::tags([
                    self::CACHE_TAG,
                    self::CACHE_TAG_PRICING_RULES,
                    self::CACHE_TAG_ITEMS,
                ])->flush();
            } else {
                Cache::flush();
            }
            Log::info('PriceType cache cleared', [
                'tags' => [
                    self::CACHE_TAG,
                    self::CACHE_TAG_PRICING_RULES,
                    self::CACHE_TAG_ITEMS,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to clear PriceType cache', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
        }
    }
}
