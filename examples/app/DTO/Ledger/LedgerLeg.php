<?php

namespace App\DTO\Ledger;

use App\Enums\Ledger\LedgerEntryDirection;

/**
 * Одна сторона проводки (дебет или кредит по конкретному счёту).
 */
class LedgerLeg
{
    public function __construct(
        public int $accountId,
        public LedgerEntryDirection $direction,
        public int $amountMinor,
    ) {}

    public static function debit(int $accountId, int $amountMinor): self
    {
        return new self($accountId, LedgerEntryDirection::Debit, $amountMinor);
    }

    public static function credit(int $accountId, int $amountMinor): self
    {
        return new self($accountId, LedgerEntryDirection::Credit, $amountMinor);
    }

    /**
     * Знаковый вклад в баланс счёта (credit +, debit −).
     */
    public function signedAmount(): int
    {
        return $this->direction->balanceSign() * $this->amountMinor;
    }
}
