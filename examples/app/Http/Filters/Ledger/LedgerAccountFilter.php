<?php

namespace App\Http\Filters\Ledger;

use App\Http\Filters\AbstractFilter;
use App\Models\Ledger\LedgerAccount;
use Illuminate\Database\Eloquent\Builder;

class LedgerAccountFilter extends AbstractFilter
{
    public const OWNER_TYPE = 'owner_type';

    public const OWNER_ID = 'owner_id';

    public const KIND = 'kind';

    public const STATUS = 'status';

    public const CURRENCY = 'currency_code';

    public const IS_SYSTEM = 'is_system';

    /**
     * @return array<string, callable>
     */
    protected function getCallbacks(): array
    {
        return [
            self::OWNER_TYPE => [$this, 'ownerType'],
            self::OWNER_ID => [$this, 'ownerId'],
            self::KIND => [$this, 'kind'],
            self::STATUS => [$this, 'status'],
            self::CURRENCY => [$this, 'currency'],
            self::IS_SYSTEM => [$this, 'isSystem'],
        ];
    }

    /** @param  Builder<LedgerAccount>  $builder */
    public function ownerType(Builder $builder, mixed $value): void
    {
        $builder->where('owner_type', $value);
    }

    /** @param  Builder<LedgerAccount>  $builder */
    public function ownerId(Builder $builder, mixed $value): void
    {
        $builder->where('owner_id', $value);
    }

    /** @param  Builder<LedgerAccount>  $builder */
    public function kind(Builder $builder, mixed $value): void
    {
        $builder->whereIn('kind', (array) $value);
    }

    /** @param  Builder<LedgerAccount>  $builder */
    public function status(Builder $builder, mixed $value): void
    {
        $builder->whereIn('status', (array) $value);
    }

    /** @param  Builder<LedgerAccount>  $builder */
    public function currency(Builder $builder, mixed $value): void
    {
        $builder->where('currency_code', $value);
    }

    /** @param  Builder<LedgerAccount>  $builder */
    public function isSystem(Builder $builder, mixed $value): void
    {
        $builder->where('is_system', (bool) $value);
    }
}
