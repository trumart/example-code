<?php

namespace App\Enums\Ledger;

/**
 * Статус операции журнала.
 */
enum LedgerTransactionStatus: string
{
    case Pending = 'pending';
    case Posted = 'posted';
    case Reversed = 'reversed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Ожидает',
            self::Posted => 'Проведена',
            self::Reversed => 'Сторнирована',
            self::Failed => 'Ошибка',
        };
    }

    /**
     * Влияет ли операция на баланс (проводки учитываются).
     */
    public function affectsBalance(): bool
    {
        return $this === self::Posted || $this === self::Reversed;
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
