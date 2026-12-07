<?php

namespace Tests\Feature\Ledger;

use App\DTO\Ledger\LedgerLeg;
use App\Enums\Ledger\LedgerAccountKind;
use App\Enums\Ledger\LedgerEntryDirection;
use App\Enums\Ledger\LedgerTransactionStatus;
use App\Enums\Ledger\LedgerTransactionType;
use App\Models\Ledger\LedgerAccount;
use App\Models\Ledger\LedgerEntry;
use App\Models\Ledger\LedgerTransaction;
use App\Models\User\User;
use App\Services\Ledger\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LedgerServiceTest extends TestCase
{
    use RefreshDatabase;

    private LedgerService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(LedgerService::class);
    }

    private function owner(): User
    {
        return User::factory()->create();
    }

    /**
     * Пробный баланс всего журнала обязан быть нулевым (главный инвариант).
     */
    private function assertTrialBalanceIsZero(): void
    {
        $this->assertSame(0, (int) LedgerAccount::query()->sum('balance_minor'), 'Пробный баланс должен быть равен нулю');
    }

    public function test_topup_credits_wallet_gross_and_records_fee(): void
    {
        $owner = $this->owner();

        $result = $this->service->topUp($owner, 100000, LedgerAccountKind::GatewayClearing, 2000);

        $this->assertTrue($result->isSuccess());

        $wallet = LedgerAccount::where('owner_id', $owner->id)->where('kind', LedgerAccountKind::CustomerWallet->value)->first();
        $gateway = LedgerAccount::where('kind', LedgerAccountKind::GatewayClearing->value)->first();
        $fees = LedgerAccount::where('kind', LedgerAccountKind::GatewayFees->value)->first();

        $this->assertSame(100000, $wallet->balance_minor);
        $this->assertSame(-98000, $gateway->balance_minor);
        $this->assertSame(-2000, $fees->balance_minor);
        $this->assertTrialBalanceIsZero();
    }

    public function test_unbalanced_posting_is_rejected(): void
    {
        $owner = $this->owner();
        $wallet = $this->service->availableToSpendMinor($owner); // резолвит счёт
        $walletAccount = LedgerAccount::where('owner_id', $owner->id)->first();
        $suspense = LedgerAccount::factory()->system(LedgerAccountKind::AdjustmentSuspense)->create();

        $result = $this->service->post(LedgerTransactionType::Adjustment, [
            LedgerLeg::credit($walletAccount->id, 500),
            LedgerLeg::credit($suspense->id, 500),
        ]);

        $this->assertTrue($result->isError());
        $this->assertSame(0, LedgerEntry::count());
    }

    public function test_insufficient_funds_blocks_withdrawal(): void
    {
        $owner = $this->owner();

        $result = $this->service->withdraw($owner, 5000);

        $this->assertTrue($result->isError());
        $this->assertSame(422, $result->code);
        $this->assertTrialBalanceIsZero();
    }

    public function test_credit_limit_allows_overdraft_up_to_limit(): void
    {
        $owner = $this->owner();
        // Кошелёк с овердрафтом 10000.
        LedgerAccount::factory()->forOwner($owner)->withCreditLimit(10000)->create();

        $ok = $this->service->withdraw($owner, 5000);
        $this->assertTrue($ok->isSuccess());

        $over = $this->service->withdraw($owner, 6000);
        $this->assertTrue($over->isError(), 'Списание сверх овердрафта должно быть отклонено');

        $wallet = LedgerAccount::where('owner_id', $owner->id)->where('kind', LedgerAccountKind::CustomerWallet->value)->first();
        $this->assertSame(-5000, $wallet->balance_minor);
    }

    public function test_hold_capture_release_flow(): void
    {
        $owner = $this->owner();
        $this->service->topUp($owner, 100000);

        $this->assertTrue($this->service->hold($owner, 60000)->isSuccess());

        $wallet = fn () => LedgerAccount::where('owner_id', $owner->id)->where('kind', LedgerAccountKind::CustomerWallet->value)->first()->balance_minor;
        $holds = fn () => LedgerAccount::where('owner_id', $owner->id)->where('kind', LedgerAccountKind::WalletHolds->value)->first()->balance_minor;

        $this->assertSame(40000, $wallet());
        $this->assertSame(60000, $holds());

        // Частичное списание резерва.
        $this->assertTrue($this->service->capture($owner, 50000)->isSuccess());
        $this->assertSame(10000, $holds());

        // Снятие остатка резерва обратно на кошелёк.
        $this->assertTrue($this->service->release($owner, 10000)->isSuccess());
        $this->assertSame(0, $holds());
        $this->assertSame(50000, $wallet());
        $this->assertTrialBalanceIsZero();
    }

    public function test_over_capture_is_blocked(): void
    {
        $owner = $this->owner();
        $this->service->topUp($owner, 100000);
        $this->service->hold($owner, 60000);

        $result = $this->service->capture($owner, 70000);

        $this->assertTrue($result->isError(), 'Нельзя списать больше зарезервированного');
    }

    public function test_idempotency_key_prevents_double_topup(): void
    {
        $owner = $this->owner();
        $key = 'topup-abc-123';

        $first = $this->service->topUp($owner, 30000, LedgerAccountKind::GatewayClearing, 0, ['idempotency_key' => $key]);
        $second = $this->service->topUp($owner, 30000, LedgerAccountKind::GatewayClearing, 0, ['idempotency_key' => $key]);

        $this->assertTrue($first->isSuccess());
        $this->assertTrue($second->isSuccess());

        $wallet = LedgerAccount::where('owner_id', $owner->id)->where('kind', LedgerAccountKind::CustomerWallet->value)->first();
        $this->assertSame(30000, $wallet->balance_minor, 'Повторный ключ не должен зачислять повторно');
        $this->assertSame(1, LedgerTransaction::where('type', LedgerTransactionType::TopUp->value)->count());
    }

    public function test_reverse_creates_mirror_and_marks_original(): void
    {
        $owner = $this->owner();
        $topup = $this->service->topUp($owner, 40000);
        /** @var LedgerTransaction $original */
        $original = $topup->getData();

        $reverse = $this->service->reverse($original);
        $this->assertTrue($reverse->isSuccess());

        $wallet = LedgerAccount::where('owner_id', $owner->id)->where('kind', LedgerAccountKind::CustomerWallet->value)->first();
        $this->assertSame(0, $wallet->balance_minor);
        $this->assertSame(LedgerTransactionStatus::Reversed, $original->fresh()->status);
        $this->assertTrialBalanceIsZero();

        // Повторное сторно запрещено.
        $again = $this->service->reverse($original->fresh());
        $this->assertTrue($again->isError());
    }

    public function test_ledger_entries_are_immutable(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Триггер неизменяемости только для PostgreSQL');
        }

        $owner = $this->owner();
        $this->service->topUp($owner, 10000);
        $entry = LedgerEntry::query()->firstOrFail();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('ledger_entries')->where('id', $entry->id)->update(['amount_minor' => 1]);
    }

    public function test_trial_balance_holds_after_mixed_sequence(): void
    {
        $a = $this->owner();
        $b = $this->owner();

        $this->service->topUp($a, 100000, LedgerAccountKind::GatewayClearing, 1500);
        $this->service->topUp($b, 50000, LedgerAccountKind::BankClearing);
        $this->service->hold($a, 30000);
        $this->service->capture($a, 20000);
        $this->service->release($a, 10000);
        $this->service->transfer($a, $b, 15000);
        $this->service->refund($b, 5000);
        $this->service->adjust($a, 700, LedgerEntryDirection::Credit);

        $this->assertTrialBalanceIsZero();
    }

    /**
     * Property-тест: при любой детерминированной случайной последовательности
     * операций главный инвариант — пробный баланс = 0 — обязан держаться после
     * КАЖДОЙ операции (успешной или отклонённой). Сид фиксирован, чтобы прогон
     * был воспроизводимым.
     */
    public function test_trial_balance_property_under_randomized_sequence(): void
    {
        mt_srand(20260708);

        $owners = [$this->owner(), $this->owner(), $this->owner()];

        // Начальное фондирование, чтобы было чем оперировать.
        foreach ($owners as $owner) {
            $this->service->topUp($owner, 500000, LedgerAccountKind::GatewayClearing);
        }
        $this->assertTrialBalanceIsZero();

        $operations = ['topUp', 'hold', 'capture', 'release', 'refund', 'withdraw', 'transfer', 'adjust'];

        for ($i = 0; $i < 120; $i++) {
            $owner = $owners[mt_rand(0, count($owners) - 1)];
            $op = $operations[mt_rand(0, count($operations) - 1)];
            $amount = mt_rand(1, 2000) * 100; // от 1 до 2000 руб, кратно рублю

            match ($op) {
                'topUp' => $this->service->topUp($owner, $amount, LedgerAccountKind::GatewayClearing),
                'hold' => $this->service->hold($owner, $amount),
                'capture' => $this->service->capture($owner, $amount),
                'release' => $this->service->release($owner, $amount),
                'refund' => $this->service->refund($owner, $amount),
                'withdraw' => $this->service->withdraw($owner, $amount),
                'transfer' => $this->service->transfer($owner, $owners[mt_rand(0, count($owners) - 1)], $amount),
                'adjust' => $this->service->adjust(
                    $owner,
                    $amount,
                    mt_rand(0, 1) === 1 ? LedgerEntryDirection::Credit : LedgerEntryDirection::Debit,
                ),
            };

            // Инвариант держится независимо от исхода операции.
            $this->assertTrialBalanceIsZero();
        }

        // И материализованный баланс каждого счёта совпадает с суммой его проводок.
        LedgerAccount::query()->orderBy('id')->each(function (LedgerAccount $account): void {
            $ledgerBalance = (int) LedgerEntry::query()
                ->where('account_id', $account->id)
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount_minor ELSE -amount_minor END), 0) AS s")
                ->value('s');

            $this->assertSame(
                $account->balance_minor,
                $ledgerBalance,
                "Кэш баланса счёта #{$account->id} должен совпадать с суммой проводок",
            );
        });
    }
}
