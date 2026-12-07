<?php

namespace App\Enums\Ledger;

/**
 * Тип счёта в плане счетов (chart of accounts).
 *
 * Баланс любого счёта вычисляется единой формулой balance = Σcredit − Σdebit.
 * «Нормальная сторона» — та, где ожидается положительный баланс.
 */
enum LedgerAccountKind: string
{
    case CustomerWallet = 'customer_wallet';
    case WalletHolds = 'wallet_holds';
    case GatewayClearing = 'gateway_clearing';
    case BankClearing = 'bank_clearing';
    case CashClearing = 'cash_clearing';
    case OrderSettlement = 'order_settlement';
    case RefundClearing = 'refund_clearing';
    case GatewayFees = 'gateway_fees';
    case AdjustmentSuspense = 'adjustment_suspense';
    case RoundingDifference = 'rounding_difference';

    // Маркетплейс (Этап 6). Первые три — счета продавца (owner = Seller),
    // остальные системные: это доходы и удержания самого маркетплейса.
    case SellerPayable = 'seller_payable';
    case SellerDeposit = 'seller_deposit';
    case SellerHolds = 'seller_holds';
    case MarketplaceCommission = 'marketplace_commission';
    case SellerPenalties = 'seller_penalties';
    case LoyaltyChargeback = 'loyalty_chargeback';

    public function label(): string
    {
        return match ($this) {
            self::CustomerWallet => 'Кошелёк клиента',
            self::WalletHolds => 'Зарезервированные средства',
            self::GatewayClearing => 'Клиринг эквайринга',
            self::BankClearing => 'Клиринг безналичных поступлений',
            self::CashClearing => 'Клиринг наличных (касса)',
            self::OrderSettlement => 'Расчёты по заказам',
            self::RefundClearing => 'Клиринг возвратов',
            self::GatewayFees => 'Комиссия эквайринга',
            self::AdjustmentSuspense => 'Суспенс ручных корректировок',
            self::RoundingDifference => 'Расхождения округления',
            self::SellerPayable => 'Задолженность перед продавцом',
            self::SellerDeposit => 'Депозит продавца',
            self::SellerHolds => 'Удержания по заказам продавца',
            self::MarketplaceCommission => 'Комиссия маркетплейса',
            self::SellerPenalties => 'Штрафы продавцов',
            self::LoyaltyChargeback => 'Удержания за лояльность',
        };
    }

    /**
     * Счета клиента (принадлежат владельцу: User/Company).
     * Остальные — системные (owner = null).
     */
    public function isOwnerAccount(): bool
    {
        return match ($this) {
            self::CustomerWallet,
            self::WalletHolds,
            self::SellerPayable,
            self::SellerDeposit,
            self::SellerHolds => true,
            default => false,
        };
    }

    public function isSystem(): bool
    {
        return ! $this->isOwnerAccount();
    }

    /**
     * Нормальная сторона счёта.
     */
    public function normalSide(): LedgerEntryDirection
    {
        return match ($this) {
            self::CustomerWallet,
            self::WalletHolds,
            self::OrderSettlement,
            // Обязательства маркетплейса и его доходы: положительный баланс —
            // «должны продавцу» / «заработано». Депозит тоже кредитовый: это
            // деньги продавца на хранении, а не актив маркетплейса.
            self::SellerPayable,
            self::SellerDeposit,
            self::SellerHolds,
            self::MarketplaceCommission,
            self::SellerPenalties,
            self::LoyaltyChargeback => LedgerEntryDirection::Credit,
            self::GatewayClearing,
            self::BankClearing,
            self::CashClearing,
            self::RefundClearing,
            self::GatewayFees => LedgerEntryDirection::Debit,
            // Суспенс/округление — двусторонние, нормальной стороны нет; условно кредит.
            self::AdjustmentSuspense,
            self::RoundingDifference => LedgerEntryDirection::Credit,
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
