<?php

namespace App\Enums\Ledger;

/**
 * Статус счёта.
 */
enum LedgerAccountStatus: string
{
    case Active = 'active';
    case Frozen = 'frozen';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Активен',
            self::Frozen => 'Заморожен',
            self::Closed => 'Закрыт',
        };
    }

    /**
     * Можно ли списывать средства со счёта в этом статусе.
     */
    public function allowsDebit(): bool
    {
        return $this === self::Active;
    }

    /**
     * Можно ли зачислять средства на счёт в этом статусе.
     */
    public function allowsCredit(): bool
    {
        return $this !== self::Closed;
    }

    /**
     * @return array<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
