<?php

namespace App\Enums\Ledger;

/**
 * Тип операции журнала.
 */
enum LedgerTransactionType: string
{
    case TopUp = 'topup';
    case OrderPayment = 'order_payment';
    case Refund = 'refund';
    case Withdrawal = 'withdrawal';
    case Hold = 'hold';
    case Capture = 'capture';
    case Release = 'release';
    case Reversal = 'reversal';
    case Adjustment = 'adjustment';
    case Transfer = 'transfer';
    case Fee = 'fee';

    public function label(): string
    {
        return match ($this) {
            self::TopUp => 'Пополнение',
            self::OrderPayment => 'Оплата заказа',
            self::Refund => 'Возврат на кошелёк',
            self::Withdrawal => 'Вывод средств',
            self::Hold => 'Резервирование',
            self::Capture => 'Списание резерва',
            self::Release => 'Снятие резерва',
            self::Reversal => 'Сторно',
            self::Adjustment => 'Ручная корректировка',
            self::Transfer => 'Перевод',
            self::Fee => 'Комиссия',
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
