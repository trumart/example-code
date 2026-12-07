<?php

namespace App\Http\Filters\Ledger;

use App\Http\Filters\AbstractFilter;
use App\Models\Ledger\LedgerTransaction;
use Illuminate\Database\Eloquent\Builder;

class LedgerTransactionFilter extends AbstractFilter
{
    public const TYPE = 'type';

    public const STATUS = 'status';

    public const SOURCE_TYPE = 'source_type';

    public const SOURCE_ID = 'source_id';

    public const CURRENCY = 'currency_code';

    public const ACCOUNT_ID = 'account_id';

    public const DATE_FROM = 'date_from';

    public const DATE_TO = 'date_to';

    /**
     * @return array<string, callable>
     */
    protected function getCallbacks(): array
    {
        return [
            self::TYPE => [$this, 'type'],
            self::STATUS => [$this, 'status'],
            self::SOURCE_TYPE => [$this, 'sourceType'],
            self::SOURCE_ID => [$this, 'sourceId'],
            self::CURRENCY => [$this, 'currency'],
            self::ACCOUNT_ID => [$this, 'accountId'],
            self::DATE_FROM => [$this, 'dateFrom'],
            self::DATE_TO => [$this, 'dateTo'],
        ];
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function type(Builder $builder, mixed $value): void
    {
        $builder->whereIn('type', (array) $value);
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function status(Builder $builder, mixed $value): void
    {
        $builder->whereIn('status', (array) $value);
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function sourceType(Builder $builder, mixed $value): void
    {
        $builder->where('source_type', $value);
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function sourceId(Builder $builder, mixed $value): void
    {
        $builder->where('source_id', $value);
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function currency(Builder $builder, mixed $value): void
    {
        $builder->where('currency_code', $value);
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function accountId(Builder $builder, mixed $value): void
    {
        $builder->whereHas('entries', function (Builder $q) use ($value): void {
            $q->where('account_id', $value);
        });
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function dateFrom(Builder $builder, mixed $value): void
    {
        $builder->where('created_at', '>=', $value);
    }

    /** @param  Builder<LedgerTransaction>  $builder */
    public function dateTo(Builder $builder, mixed $value): void
    {
        $builder->where('created_at', '<=', $value);
    }
}
