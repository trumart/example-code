<?php

namespace App\Services\Ledger;

use App\DTO\Ledger\LedgerLeg;
use App\DTO\ServiceResult;
use App\Enums\Ledger\LedgerAccountKind;
use App\Enums\Ledger\LedgerAccountStatus;
use App\Enums\Ledger\LedgerEntryDirection;
use App\Enums\Ledger\LedgerTransactionStatus;
use App\Enums\Ledger\LedgerTransactionType;
use App\Exceptions\Ledger\InsufficientFundsException;
use App\Models\Ledger\LedgerAccount;
use App\Models\Ledger\LedgerEntry;
use App\Models\Ledger\LedgerIdempotencyKey;
use App\Models\Ledger\LedgerTransaction;
use App\Repositories\Ledger\LedgerAccountRepository;
use App\Repositories\Ledger\LedgerTransactionRepository;
use App\Services\Service;
use App\Services\Traits\CacheTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ядро журнала двойной записи: единый примитив post() + доменные операции
 * (пополнение, резерв/списание, возврат, вывод, сторно, корректировка, перевод).
 */
class LedgerService extends Service
{
    use CacheTrait;

    public const CACHE_TAG = 'ledger';

    public function __construct(
        private LedgerAccountRepository $accountRepository,
        private LedgerTransactionRepository $transactionRepository,
    ) {}

    /**
     * Единый примитив проведения операции. Гарантирует Σdebit=Σcredit,
     * атомарность (DB::transaction + lockForUpdate), достаточность средств
     * с учётом кредитного лимита и идемпотентность по ключу.
     *
     * @param  array<int, LedgerLeg>  $legs
     * @param  array<string, mixed>  $options
     */
    public function post(LedgerTransactionType $type, array $legs, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $error = $this->validateLegs($legs);
        if ($error !== null) {
            return $this->fail($error);
        }

        $key = $this->idempotencyKeyFromOptions($options);
        if ($key !== null) {
            $hash = isset($options['request_hash']) && is_string($options['request_hash']) ? $options['request_hash'] : null;
            $claimed = $this->claimIdempotencyKey($key, $type->value, $hash);
            if ($claimed instanceof ServiceResult) {
                return $claimed;
            }
        }

        try {
            $transaction = DB::transaction(fn (): LedgerTransaction => $this->applyPosting($type, $legs, $currency, $options));
        } catch (InsufficientFundsException $e) {
            $this->releaseIdempotencyKey($key);

            return $this->fail($e->getMessage(), 422);
        } catch (\Throwable $e) {
            $this->releaseIdempotencyKey($key);
            Log::channel('error')->error('Ledger post failed', ['exception' => $e, 'type' => $type->value]);

            return $this->fail('Не удалось провести операцию');
        }

        if ($key !== null) {
            $this->completeIdempotencyKey($key, $transaction);
        }

        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->flushCache());
        } else {
            $this->flushCache();
        }

        return $this->ok($transaction, 'Операция проведена');
    }

    /**
     * Пополнение кошелька. Источник — клиринг (эквайринг/безнал). Комиссия
     * эквайринга (если есть) относится на счёт gateway_fees, клиенту зачисляется
     * брутто.
     *
     * @param  array<string, mixed>  $options
     */
    public function topUp(
        Model $owner,
        int $amountMinor,
        LedgerAccountKind $sourceKind = LedgerAccountKind::GatewayClearing,
        int $feeMinor = 0,
        array $options = [],
    ): ServiceResult {
        $currency = $this->currencyFromOptions($options);

        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);

        $limit = $this->guardTopUpLimits($wallet, $amountMinor);
        if ($limit instanceof ServiceResult) {
            return $limit;
        }

        $clearing = $this->accountRepository->resolveSystemAccount($sourceKind, $currency);

        $legs = [
            LedgerLeg::debit($clearing->id, $amountMinor - $feeMinor),
            LedgerLeg::credit($wallet->id, $amountMinor),
        ];

        if ($feeMinor > 0) {
            $fees = $this->accountRepository->resolveSystemAccount(LedgerAccountKind::GatewayFees, $currency);
            $legs[] = LedgerLeg::debit($fees->id, $feeMinor);
        }

        return $this->post(LedgerTransactionType::TopUp, $legs, $options);
    }

    /**
     * Вывод средств с кошелька (в клиринг возвратов → далее шлюз).
     *
     * @param  array<string, mixed>  $options
     */
    public function withdraw(Model $owner, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);
        $refund = $this->accountRepository->resolveSystemAccount(LedgerAccountKind::RefundClearing, $currency);

        return $this->post(LedgerTransactionType::Withdrawal, [
            LedgerLeg::debit($wallet->id, $amountMinor),
            LedgerLeg::credit($refund->id, $amountMinor),
        ], $options);
    }

    /**
     * Резерв средств под заказ (перевод кошелёк → холды).
     *
     * @param  array<string, mixed>  $options
     */
    public function hold(Model $owner, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);
        $holds = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::WalletHolds, $currency);

        return $this->post(LedgerTransactionType::Hold, [
            LedgerLeg::debit($wallet->id, $amountMinor),
            LedgerLeg::credit($holds->id, $amountMinor),
        ], $options);
    }

    /**
     * Прямая оплата заказа с кошелька без резерва (кошелёк → расчёты по заказам).
     * Немедленное списание для MVP оплаты заказа с баланса.
     *
     * @param  array<string, mixed>  $options
     */
    public function charge(Model $owner, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);

        return $this->postOrderPayment($wallet->id, $amountMinor, $options);
    }

    /**
     * Зачесть часть оплаты, ранее зачисленную по этой финансовой операции.
     * Вызывается под блокировкой исходной финансовой операции.
     */
    public function chargeFinanceDistribution(int $financeId, int $orderId, int $amountMinor, ?int $initiatedBy): ServiceResult
    {
        $credit = $this->transactionRepository->findPostedFinanceTopUpCredit($financeId);
        if ($credit === null || $amountMinor <= 0) {
            return $this->ok();
        }

        return $this->postOrderPayment($credit->account_id, min($amountMinor, $credit->amount_minor), [
            'currency_code' => $credit->currency_code,
            'source_type' => 'order',
            'source_id' => $orderId,
            'parent_transaction_id' => $credit->transaction_id,
            'initiated_by' => $initiatedBy,
            'actor_type' => $initiatedBy === null ? 'system' : 'user',
            'idempotency_key' => 'finance_order_distribution:'.$financeId,
            'description' => 'Зачёт поступления по финансовой операции #'.$financeId,
        ]);
    }

    /** @param array<string, mixed> $options */
    private function postOrderPayment(int $walletId, int $amountMinor, array $options): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);
        $settlement = $this->accountRepository->resolveSystemAccount(LedgerAccountKind::OrderSettlement, $currency);

        return $this->post(LedgerTransactionType::OrderPayment, [
            LedgerLeg::debit($walletId, $amountMinor),
            LedgerLeg::credit($settlement->id, $amountMinor),
        ], $options);
    }

    /**
     * Списание зарезервированного (холды → расчёты по заказам). Поддерживает
     * частичное и многократное списание — ограничено остатком холда.
     *
     * @param  array<string, mixed>  $options
     */
    public function capture(Model $owner, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $holds = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::WalletHolds, $currency);
        $settlement = $this->accountRepository->resolveSystemAccount(LedgerAccountKind::OrderSettlement, $currency);

        return $this->post(LedgerTransactionType::Capture, [
            LedgerLeg::debit($holds->id, $amountMinor),
            LedgerLeg::credit($settlement->id, $amountMinor),
        ], $options);
    }

    /**
     * Снятие резерва обратно на кошелёк (отмена/таймаут).
     *
     * @param  array<string, mixed>  $options
     */
    public function release(Model $owner, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $holds = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::WalletHolds, $currency);
        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);

        return $this->post(LedgerTransactionType::Release, [
            LedgerLeg::debit($holds->id, $amountMinor),
            LedgerLeg::credit($wallet->id, $amountMinor),
        ], $options);
    }

    /**
     * Возврат по заказу на кошелёк (расчёты по заказам → кошелёк).
     *
     * @param  array<string, mixed>  $options
     */
    public function refund(Model $owner, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $settlement = $this->accountRepository->resolveSystemAccount(LedgerAccountKind::OrderSettlement, $currency);
        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);

        return $this->post(LedgerTransactionType::Refund, [
            LedgerLeg::debit($settlement->id, $amountMinor),
            LedgerLeg::credit($wallet->id, $amountMinor),
        ], $options);
    }

    /**
     * Ручная корректировка кошелька через суспенс-счёт (maker-checker снаружи).
     *
     * @param  array<string, mixed>  $options
     */
    public function adjust(Model $owner, int $amountMinor, LedgerEntryDirection $walletSide, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);
        $suspense = $this->accountRepository->resolveSystemAccount(LedgerAccountKind::AdjustmentSuspense, $currency);

        $legs = $walletSide === LedgerEntryDirection::Credit
            ? [LedgerLeg::credit($wallet->id, $amountMinor), LedgerLeg::debit($suspense->id, $amountMinor)]
            : [LedgerLeg::debit($wallet->id, $amountMinor), LedgerLeg::credit($suspense->id, $amountMinor)];

        return $this->post(LedgerTransactionType::Adjustment, $legs, $options);
    }

    /**
     * Перевод между кошельками двух владельцев.
     *
     * @param  array<string, mixed>  $options
     */
    public function transfer(Model $from, Model $to, int $amountMinor, array $options = []): ServiceResult
    {
        $currency = $this->currencyFromOptions($options);

        $fromWallet = $this->accountRepository->resolveOwnerAccount($from, LedgerAccountKind::CustomerWallet, $currency);
        $toWallet = $this->accountRepository->resolveOwnerAccount($to, LedgerAccountKind::CustomerWallet, $currency);

        return $this->post(LedgerTransactionType::Transfer, [
            LedgerLeg::debit($fromWallet->id, $amountMinor),
            LedgerLeg::credit($toWallet->id, $amountMinor),
        ], $options);
    }

    /**
     * Сторно ранее проведённой операции (зеркальные проводки). Сторнировать
     * можно только один раз.
     *
     * @param  array<string, mixed>  $options
     */
    public function reverse(LedgerTransaction $original, array $options = []): ServiceResult
    {
        if ($original->status === LedgerTransactionStatus::Reversed) {
            return $this->fail('Операция уже сторнирована', 422);
        }

        if ($this->transactionRepository->findReversalOf($original->id) !== null) {
            return $this->fail('Операция уже сторнирована', 422);
        }

        $legs = $original->entries->map(fn (LedgerEntry $entry): LedgerLeg => new LedgerLeg(
            $entry->account_id,
            $entry->direction->opposite(),
            $entry->amount_minor,
        ))->all();

        if ($legs === []) {
            return $this->fail('У операции нет проводок для сторно', 422);
        }

        $options = array_merge($options, [
            'currency_code' => $original->currency_code,
            'reversed_transaction_id' => $original->id,
        ]);

        $result = $this->post(LedgerTransactionType::Reversal, $legs, $options);

        if ($result->isSuccess()) {
            $original->status = LedgerTransactionStatus::Reversed;
            $original->save();
        }

        return $result;
    }

    /**
     * Доступный к трате баланс кошелька (копейки) с учётом кредитного лимита.
     */
    public function availableToSpendMinor(Model $owner, string $currency = 'RUB'): int
    {
        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);

        return $wallet->availableToSpendMinor();
    }

    /**
     * Сводка по кошельку владельца: баланс, зарезервировано, доступно (копейки).
     *
     * @return array{currency: string, balance_minor: int, held_minor: int, available_minor: int, credit_limit_minor: int}
     */
    public function walletSummary(Model $owner, string $currency = 'RUB'): array
    {
        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);
        $holds = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::WalletHolds, $currency);

        return [
            'currency' => $currency,
            'balance_minor' => $wallet->balance_minor,
            'held_minor' => $holds->balance_minor,
            'available_minor' => $wallet->availableToSpendMinor(),
            'credit_limit_minor' => $wallet->credit_limit_minor,
        ];
    }

    /**
     * Счёт-кошелёк владельца (создаётся при первом обращении).
     */
    public function walletAccount(Model $owner, string $currency = 'RUB'): LedgerAccount
    {
        return $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);
    }

    /**
     * Выписка по кошельку владельца (проводки, свежие первыми).
     *
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function walletStatement(Model $owner, int $perPage = 30, string $currency = 'RUB'): LengthAwarePaginator
    {
        $wallet = $this->accountRepository->resolveOwnerAccount($owner, LedgerAccountKind::CustomerWallet, $currency);

        return $this->transactionRepository->statementForAccount($wallet->id, $perPage);
    }

    /**
     * Список счетов журнала для админ-панели (с фильтрами).
     *
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, LedgerAccount>|\Illuminate\Support\Collection<int, LedgerAccount>
     */
    public function paginateAccounts(array $filters, ?int $perPage = 30): LengthAwarePaginator|\Illuminate\Support\Collection
    {
        return $this->accountRepository->index($filters, $perPage);
    }

    public function findAccount(int $id): ?LedgerAccount
    {
        return $this->accountRepository->find($id);
    }

    /**
     * Выписка по конкретному счёту (для админ-панели).
     *
     * @return LengthAwarePaginator<int, LedgerEntry>
     */
    public function accountStatement(int $accountId, int $perPage = 30): LengthAwarePaginator
    {
        return $this->transactionRepository->statementForAccount($accountId, $perPage);
    }

    /**
     * Курсор по всем проводкам счёта для потокового экспорта выписки (CSV).
     *
     * @return \Illuminate\Support\LazyCollection<int, LedgerEntry>
     */
    public function accountStatementForExport(int $accountId): \Illuminate\Support\LazyCollection
    {
        return $this->transactionRepository->statementCursor($accountId);
    }

    /**
     * Ручная корректировка баланса конкретного кошелька клиента (админ, maker-checker
     * снаружи). Разрешена только для счетов-кошельков с владельцем; проводится через
     * суспенс-счёт корректировок.
     *
     * @param  array<string, mixed>  $options
     */
    public function adjustAccount(LedgerAccount $account, int $amountMinor, LedgerEntryDirection $walletSide, array $options = []): ServiceResult
    {
        if ($account->kind !== LedgerAccountKind::CustomerWallet || $account->owner_type === null) {
            return $this->fail('Корректировка доступна только для кошелька клиента', 422);
        }

        $owner = $account->owner;
        if ($owner === null) {
            return $this->fail('Владелец счёта не найден', 422);
        }

        return $this->adjust($owner, $amountMinor, $walletSide, array_merge($options, [
            'currency_code' => $account->currency_code,
        ]));
    }

    /**
     * Перевод средств между двумя кошельками клиентов (админ). Оба счёта должны
     * быть кошельками с владельцами, разными, в одной валюте.
     *
     * @param  array<string, mixed>  $options
     */
    public function transferBetweenAccounts(LedgerAccount $from, LedgerAccount $to, int $amountMinor, array $options = []): ServiceResult
    {
        if ($from->id === $to->id) {
            return $this->fail('Нельзя перевести средства на тот же счёт', 422);
        }

        foreach ([$from, $to] as $account) {
            if ($account->kind !== LedgerAccountKind::CustomerWallet || $account->owner_type === null) {
                return $this->fail('Перевод возможен только между кошельками клиентов', 422);
            }
        }

        if ($from->currency_code !== $to->currency_code) {
            return $this->fail('Перевод между счетами в разных валютах не поддерживается', 422);
        }

        $fromOwner = $from->owner;
        $toOwner = $to->owner;
        if ($fromOwner === null || $toOwner === null) {
            return $this->fail('Владелец счёта не найден', 422);
        }

        return $this->transfer($fromOwner, $toOwner, $amountMinor, array_merge($options, [
            'currency_code' => $from->currency_code,
        ]));
    }

    /**
     * Сменить статус счёта (заморозка/разморозка/закрытие). Закрыть можно только
     * счёт с нулевым балансом (банковское правило — нельзя «потерять» деньги).
     */
    public function changeAccountStatus(LedgerAccount $account, LedgerAccountStatus $status): ServiceResult
    {
        if ($account->status === $status) {
            return $this->fail('Счёт уже в этом статусе', 422);
        }

        if ($status === LedgerAccountStatus::Closed && $account->balance_minor !== 0) {
            return $this->fail('Нельзя закрыть счёт с ненулевым балансом', 422);
        }

        $account->status = $status;
        $account->save();

        $this->flushCache();

        return $this->ok($account->refresh(), 'Статус счёта обновлён');
    }

    /**
     * Отчёт «пробный баланс» для админ-панели: главный инвариант (Σ = 0) и
     * построчная сверка материализованного баланса каждого счёта с суммой его
     * проводок.
     *
     * @return array{is_balanced: bool, total_minor: int, mismatches: int, accounts: array<int, array<string, mixed>>}
     */
    public function trialBalanceReport(): array
    {
        $rows = [];
        $mismatches = 0;

        LedgerAccount::query()->orderBy('id')->each(function (LedgerAccount $account) use (&$rows, &$mismatches): void {
            $raw = LedgerEntry::query()
                ->where('account_id', $account->id)
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount_minor ELSE -amount_minor END), 0) AS s")
                ->value('s');
            $ledgerBalance = is_numeric($raw) ? (int) $raw : 0;
            $matches = $ledgerBalance === $account->balance_minor;

            if (! $matches) {
                $mismatches++;
            }

            $rows[] = [
                'id' => $account->id,
                'kind' => $account->kind->value,
                'kind_label' => $account->kind->label(),
                'owner_type' => $account->owner_type,
                'owner_id' => $account->owner_id,
                'is_system' => $account->is_system,
                'currency' => $account->currency_code,
                'balance_minor' => $account->balance_minor,
                'ledger_balance_minor' => $ledgerBalance,
                'matches' => $matches,
            ];
        });

        $total = (int) LedgerAccount::query()->sum('balance_minor');

        return [
            'is_balanced' => $total === 0 && $mismatches === 0,
            'total_minor' => $total,
            'mismatches' => $mismatches,
            'accounts' => $rows,
        ];
    }

    /**
     * Снять все истёкшие резервы (holds) обратно на кошельки. Возвращает число
     * обработанных резервов.
     */
    public function releaseExpiredHolds(): ServiceResult
    {
        $released = 0;

        foreach ($this->transactionRepository->expiredHolds() as $hold) {
            $remaining = $this->transactionRepository->remainingHoldMinor($hold);
            if ($remaining <= 0) {
                continue;
            }

            $owner = $this->resolveHoldOwner($hold);
            if ($owner === null) {
                continue;
            }

            $result = $this->release($owner, $remaining, [
                'currency_code' => $hold->currency_code,
                'parent_transaction_id' => $hold->id,
                'source_type' => $hold->source_type,
                'source_id' => $hold->source_id,
                'description' => 'Автоснятие истёкшего резерва',
            ]);

            if ($result->isSuccess()) {
                $released++;
            }
        }

        return $this->ok(['released' => $released], 'Истёкшие резервы обработаны');
    }

    /**
     * Владелец резерва — по счёту холдов, затронутому операцией.
     */
    private function resolveHoldOwner(LedgerTransaction $hold): ?Model
    {
        $holdsAccount = LedgerAccount::query()
            ->where('kind', LedgerAccountKind::WalletHolds->value)
            ->whereHas('entries', fn (Builder $q) => $q->where('transaction_id', $hold->id))
            ->first();

        return $holdsAccount?->owner;
    }

    /**
     * Проведение проводок под блокировкой счетов (внутри DB::transaction).
     *
     * @param  array<int, LedgerLeg>  $legs
     * @param  array<string, mixed>  $options
     */
    private function applyPosting(LedgerTransactionType $type, array $legs, string $currency, array $options): LedgerTransaction
    {
        $accountIds = array_map(static fn (LedgerLeg $leg): int => $leg->accountId, $legs);
        $accounts = $this->accountRepository->lockByIds($accountIds)->keyBy('id');

        foreach ($legs as $leg) {
            /** @var LedgerAccount|null $account */
            $account = $accounts->get($leg->accountId);

            if ($account === null) {
                throw new \RuntimeException("Счёт не найден: {$leg->accountId}");
            }
            if ($account->currency_code !== $currency) {
                throw new \RuntimeException('Валюта счёта не совпадает с валютой операции');
            }
            if ($leg->direction === LedgerEntryDirection::Debit && ! $account->status->allowsDebit()) {
                throw new InsufficientFundsException('Счёт недоступен для списания');
            }
            if ($leg->direction === LedgerEntryDirection::Credit && ! $account->status->allowsCredit()) {
                throw new \RuntimeException('Счёт недоступен для зачисления');
            }
        }

        $transaction = LedgerTransaction::create([
            'type' => $type,
            'status' => $options['status'] ?? LedgerTransactionStatus::Posted,
            'currency_code' => $currency,
            'source_type' => $options['source_type'] ?? null,
            'source_id' => $options['source_id'] ?? null,
            'reversed_transaction_id' => $options['reversed_transaction_id'] ?? null,
            'parent_transaction_id' => $options['parent_transaction_id'] ?? null,
            'expires_at' => $options['expires_at'] ?? null,
            'initiated_by' => $options['initiated_by'] ?? null,
            'actor_type' => $options['actor_type'] ?? 'system',
            'description' => $options['description'] ?? null,
            'meta' => $options['meta'] ?? null,
        ]);

        $working = [];
        foreach ($accounts as $account) {
            $working[$account->id] = $account->balance_minor;
        }

        foreach ($legs as $leg) {
            /** @var LedgerAccount $account */
            $account = $accounts->get($leg->accountId);

            $working[$leg->accountId] += $leg->signedAmount();
            $newBalance = $working[$leg->accountId];

            // Достаточность средств для счетов клиента (с учётом овердрафта).
            // Для холдов credit_limit = 0 → нельзя списать больше зарезервированного.
            if (! $account->is_system && ($newBalance + $account->credit_limit_minor) < 0) {
                throw new InsufficientFundsException('Недостаточно средств на счёте');
            }
            // Лимит максимального баланса (AML), если задан.
            if ($account->max_balance_minor !== null && $newBalance > $account->max_balance_minor) {
                throw new \RuntimeException('Превышен лимит максимального баланса счёта');
            }

            LedgerEntry::create([
                'transaction_id' => $transaction->id,
                'account_id' => $leg->accountId,
                'direction' => $leg->direction,
                'amount_minor' => $leg->amountMinor,
                'currency_code' => $currency,
                'balance_after_minor' => $newBalance,
            ]);
        }

        foreach ($accounts as $account) {
            if ($working[$account->id] !== $account->balance_minor) {
                $account->balance_minor = $working[$account->id];
                $account->save();
            }
        }

        return $transaction->load('entries');
    }

    /**
     * Контроль лимитов пополнения (AML-lite). По умолчанию лимиты отключены
     * (config('ledger.limits.*') = null). При превышении — режим 'block' отклоняет
     * операцию (429), режим 'flag' пропускает, записав предупреждение в лог.
     */
    private function guardTopUpLimits(LedgerAccount $wallet, int $amountMinor): ?ServiceResult
    {
        $violations = [];

        $daily = $this->intConfig('ledger.limits.daily_topup_minor');
        if ($daily !== null) {
            $todaySum = $this->transactionRepository->topUpSumForAccountSince($wallet->id, now()->startOfDay());
            if ($todaySum + $amountMinor > $daily) {
                $violations[] = 'дневной лимит пополнения';
            }
        }

        $window = $this->intConfig('ledger.limits.velocity.window_minutes') ?? 60;
        $since = now()->subMinutes(max(1, $window));

        $maxCount = $this->intConfig('ledger.limits.velocity.max_count');
        if ($maxCount !== null) {
            $count = $this->transactionRepository->topUpCountForAccountSince($wallet->id, $since);
            if ($count + 1 > $maxCount) {
                $violations[] = 'частота пополнений за окно';
            }
        }

        $maxSum = $this->intConfig('ledger.limits.velocity.max_sum_minor');
        if ($maxSum !== null) {
            $windowSum = $this->transactionRepository->topUpSumForAccountSince($wallet->id, $since);
            if ($windowSum + $amountMinor > $maxSum) {
                $violations[] = 'сумма пополнений за окно';
            }
        }

        if ($violations === []) {
            return null;
        }

        $modeRaw = config('ledger.limits.on_exceed', 'flag');
        $mode = is_string($modeRaw) ? $modeRaw : 'flag';

        Log::channel('error')->warning('Ledger topup limit exceeded', [
            'account_id' => $wallet->id,
            'owner_type' => $wallet->owner_type,
            'owner_id' => $wallet->owner_id,
            'amount_minor' => $amountMinor,
            'violations' => $violations,
            'mode' => $mode,
        ]);

        if ($mode === 'block') {
            return $this->fail('Превышены лимиты пополнения: '.implode(', ', $violations), 429);
        }

        return null;
    }

    /**
     * Прочитать числовое значение конфига как int (или null, если не задано/не число).
     */
    private function intConfig(string $key): ?int
    {
        $value = config($key);

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Проверка сбалансированности проводки: суммы > 0 и Σdebit = Σcredit.
     *
     * @param  array<int, LedgerLeg>  $legs
     */
    private function validateLegs(array $legs): ?string
    {
        if (count($legs) < 2) {
            return 'Проводка должна содержать минимум две стороны';
        }

        $debit = 0;
        $credit = 0;

        foreach ($legs as $leg) {
            if ($leg->amountMinor <= 0) {
                return 'Сумма проводки должна быть положительной';
            }

            match ($leg->direction) {
                LedgerEntryDirection::Debit => $debit += $leg->amountMinor,
                LedgerEntryDirection::Credit => $credit += $leg->amountMinor,
            };
        }

        if ($debit !== $credit) {
            return 'Проводка не сбалансирована: сумма дебета не равна сумме кредита';
        }

        return null;
    }

    /**
     * Захватить ключ идемпотентности. Возвращает ServiceResult, если операция с
     * этим ключом уже выполнена (успех) или выполняется (409); null — ключ наш.
     */
    private function claimIdempotencyKey(string $key, string $operation, ?string $hash): ?ServiceResult
    {
        try {
            // Savepoint: при гонке неудачный INSERT (unique) откатит только
            // вложенную транзакцию, не аборти́в внешнюю (важно для PostgreSQL).
            DB::transaction(fn () => LedgerIdempotencyKey::create([
                'key' => $key,
                'operation' => $operation,
                'request_hash' => $hash,
                'status' => LedgerIdempotencyKey::STATUS_IN_PROGRESS,
                'expires_at' => now()->addDay(),
            ]));

            return null;
        } catch (UniqueConstraintViolationException) {
            $existing = LedgerIdempotencyKey::find($key);

            if ($existing === null) {
                return null;
            }

            if ($existing->status === LedgerIdempotencyKey::STATUS_DONE && $existing->transaction_id !== null) {
                return $this->ok(
                    $this->transactionRepository->find($existing->transaction_id),
                    'Операция уже была проведена (идемпотентно)',
                );
            }

            return $this->fail('Операция с этим ключом уже выполняется', 409);
        }
    }

    private function completeIdempotencyKey(string $key, LedgerTransaction $transaction): void
    {
        LedgerIdempotencyKey::whereKey($key)->update([
            'status' => LedgerIdempotencyKey::STATUS_DONE,
            'transaction_id' => $transaction->id,
            'response' => ['transaction_uuid' => $transaction->uuid],
        ]);
    }

    private function releaseIdempotencyKey(?string $key): void
    {
        if ($key !== null) {
            LedgerIdempotencyKey::whereKey($key)->delete();
        }
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function currencyFromOptions(array $options): string
    {
        $currency = $options['currency_code'] ?? 'RUB';

        return is_string($currency) ? $currency : 'RUB';
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function idempotencyKeyFromOptions(array $options): ?string
    {
        $key = $options['idempotency_key'] ?? null;

        return is_string($key) ? $key : null;
    }

    private function flushCache(): void
    {
        if ($this->supportsTagging()) {
            try {
                \Illuminate\Support\Facades\Cache::tags([self::CACHE_TAG])->flush();
            } catch (\Throwable $e) {
                Log::channel('error')->warning('Ledger cache flush failed', ['exception' => $e]);
            }
        }
    }
}
