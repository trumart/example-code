<?php

namespace App\Enums\Ledger;

/**
 * Сторона проводки (дебет/кредит).
 */
enum LedgerEntryDirection: string
{
    case Debit = 'debit';
    case Credit = 'credit';

    public function label(): string
    {
        return match ($this) {
            self::Debit => 'Дебет',
            self::Credit => 'Кредит',
        };
    }

    /**
     * Противоположная сторона (для сторнирования).
     */
    public function opposite(): self
    {
        return match ($this) {
            self::Debit => self::Credit,
            self::Credit => self::Debit,
        };
    }

    /**
     * Знак вклада стороны в баланс по формуле balance = Σcredit − Σdebit.
     */
    public function balanceSign(): int
    {
        return match ($this) {
            self::Credit => 1,
            self::Debit => -1,
        };
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
