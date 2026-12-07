<?php

namespace App\Repositories\Ledger;

use App\Enums\Ledger\LedgerAccountKind;
use App\Enums\Ledger\LedgerAccountStatus;
use App\Http\Filters\Ledger\LedgerAccountFilter;
use App\Models\Ledger\LedgerAccount;
use App\Repositories\Traits\Filterable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class LedgerAccountRepository
{
    use Filterable;

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LedgerAccount>|Collection<int, LedgerAccount>
     */
    public function index(array $filters, ?int $perPage = 30): LengthAwarePaginator|Collection
    {
        $filter = new LedgerAccountFilter($filters);

        $query = LedgerAccount::query()
            ->with('owner')
            ->filter($filter)
            ->orderByDesc('id');

        return match (true) {
            $perPage === null || $perPage === 0 => $query->get(),
            default => $query->paginate($perPage)->withQueryString(),
        };
    }

    public function find(int $id): ?LedgerAccount
    {
        return LedgerAccount::find($id);
    }

    /**
     * Кошелёк владельца (user/company). Создаёт при отсутствии.
     */
    public function resolveOwnerAccount(Model $owner, LedgerAccountKind $kind, string $currency = 'RUB'): LedgerAccount
    {
        return LedgerAccount::firstOrCreate(
            [
                'owner_type' => $owner->getMorphClass(),
                'owner_id' => $owner->getKey(),
                'kind' => $kind,
                'currency_code' => $currency,
            ],
            [
                'status' => LedgerAccountStatus::Active,
                'is_system' => false,
            ],
        );
    }

    /**
     * Системный счёт (owner = null). Создаёт при отсутствии.
     */
    public function resolveSystemAccount(LedgerAccountKind $kind, string $currency = 'RUB'): LedgerAccount
    {
        return LedgerAccount::firstOrCreate(
            [
                'owner_type' => null,
                'owner_id' => null,
                'kind' => $kind,
                'currency_code' => $currency,
            ],
            [
                'status' => LedgerAccountStatus::Active,
                'is_system' => true,
            ],
        );
    }

    /**
     * Заблокировать счета на запись (внутри транзакции), в детерминированном
     * порядке по id — против взаимных блокировок.
     *
     * @param  array<int, int>  $ids
     * @return EloquentCollection<int, LedgerAccount>
     */
    public function lockByIds(array $ids): EloquentCollection
    {
        return LedgerAccount::query()
            ->whereIn('id', array_values(array_unique($ids)))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }
}
