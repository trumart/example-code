<?php

namespace App\Repositories\Ledger;

use App\Enums\Ledger\LedgerAccountKind;
use App\Enums\Ledger\LedgerEntryDirection;
use App\Enums\Ledger\LedgerTransactionStatus;
use App\Enums\Ledger\LedgerTransactionType;
use App\Http\Filters\Ledger\LedgerTransactionFilter;
use App\Models\Ledger\LedgerEntry;
use App\Models\Ledger\LedgerTransaction;
use App\Repositories\Traits\Filterable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class LedgerTransactionRepository
{
    use Filterable;

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LedgerTransaction>|Collection<int, LedgerTransaction>
     */
    public function index(array $filters, ?int $perPage = 30): LengthAwarePaginator|Collection
    {
        $filter = new LedgerTransactionFilter($filters);

        $query = LedgerTransaction::query()
            ->with('entries')
            ->filter($filter)
            ->orderByDesc('id');

        return match (true) {
            $perPage === null || $perPage === 0 => $query->get(),
            default => $query->paginate($perPage)->withQueryString(),
        };
    }

    public function find(int $id): ?LedgerTransaction
    {
        return LedgerTransaction::find($id);
    }

    public function findPostedFinanceTopUpCredit(int $financeId): ?LedgerEntry
    {
        return LedgerEntry::query()
            ->where('direction', LedgerEntryDirection::Credit->value)
            ->whereHas('account', fn (Builder $query) => $query->where('kind', LedgerAccountKind::CustomerWallet->value))
            ->whereHas('transaction', fn (Builder $query) => $query
                ->where('source_type', 'finance')
                ->where('source_id', $financeId)
                ->where('type', LedgerTransactionType::TopUp->value)
                ->where('status', LedgerTransactionStatus::Posted->value))
            ->first();
    }

    /**
     * Уже проведённое сторно данной операции (для защиты от повторного сторно).
     */
    public function findReversalOf(int $transactionId): ?LedgerTransaction
    {
        return LedgerTransaction::query()
            ->where('reversed_transaction_id', $transactionId)
            ->first();
    }

    /**
     * Проведённые резервы (hold) с истёкшим сроком.
     *
     * @return EloquentCollection<int, LedgerTransaction>
     */
    public function expiredHolds(): EloquentCollection
    {
        return LedgerTransaction::query()
            ->where('type', LedgerTransactionType::Hold->value)
            ->where('status', LedgerTransactionStatus::Posted->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();
    }

    /**
     * Выписка по счёту: проводки счёта с операцией, свежие первыми.
     *
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function statementForAccount(int $accountId, int $perPage = 30): LengthAwarePaginator
    {
        return LedgerEntry::query()
            ->where('account_id', $accountId)
            ->with('transaction')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Сумма пополнений (topup) кошелька-счёта с момента $since (копейки).
     */
    public function topUpSumForAccountSince(int $accountId, \DateTimeInterface $since): int
    {
        return (int) LedgerEntry::query()
            ->where('account_id', $accountId)
            ->where('direction', LedgerEntryDirection::Credit->value)
            ->where('created_at', '>=', $since)
            ->whereHas('transaction', fn (Builder $q) => $q->where('type', LedgerTransactionType::TopUp->value))
            ->sum('amount_minor');
    }

    /**
     * Число пополнений (topup) кошелька-счёта с момента $since.
     */
    public function topUpCountForAccountSince(int $accountId, \DateTimeInterface $since): int
    {
        return LedgerEntry::query()
            ->where('account_id', $accountId)
            ->where('direction', LedgerEntryDirection::Credit->value)
            ->where('created_at', '>=', $since)
            ->whereHas('transaction', fn (Builder $q) => $q->where('type', LedgerTransactionType::TopUp->value))
            ->count();
    }

    /**
     * Курсор по всем проводкам счёта (для потокового экспорта выписки), свежие первыми.
     *
     * @return \Illuminate\Support\LazyCollection<int, LedgerEntry>
     */
    public function statementCursor(int $accountId): \Illuminate\Support\LazyCollection
    {
        return LedgerEntry::query()
            ->where('account_id', $accountId)
            ->with('transaction')
            ->orderByDesc('id')
            ->cursor();
    }

    /**
     * Незакрытый остаток резерва (копейки): сумма резерва минус уже списанное/снятое
     * дочерними операциями (capture/release с parent_transaction_id = hold).
     */
    public function remainingHoldMinor(LedgerTransaction $hold): int
    {
        $holdsEntry = LedgerEntry::query()
            ->where('transaction_id', $hold->id)
            ->where('direction', LedgerEntryDirection::Credit->value)
            ->whereHas('account', fn (Builder $q) => $q->where('kind', LedgerAccountKind::WalletHolds->value))
            ->first();

        if ($holdsEntry === null) {
            return 0;
        }

        $consumed = (int) LedgerEntry::query()
            ->where('account_id', $holdsEntry->account_id)
            ->where('direction', LedgerEntryDirection::Debit->value)
            ->whereHas('transaction', fn (Builder $q) => $q->where('parent_transaction_id', $hold->id))
            ->sum('amount_minor');

        return max(0, $holdsEntry->amount_minor - $consumed);
    }
}
