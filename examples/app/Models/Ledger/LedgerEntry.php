<?php

namespace App\Models\Ledger;

use App\Enums\Ledger\LedgerEntryDirection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Строка проводки (дебет/кредит). Append-only: не редактируется и не удаляется
 * (защита триггером на уровне БД).
 *
 * @property int $id
 * @property int $transaction_id
 * @property int $account_id
 * @property LedgerEntryDirection $direction
 * @property int $amount_minor
 * @property string $currency_code
 * @property int $balance_after_minor
 */
class LedgerEntry extends Model
{
    protected $table = 'ledger_entries';

    public const UPDATED_AT = null;

    protected $fillable = [
        'transaction_id',
        'account_id',
        'direction',
        'amount_minor',
        'currency_code',
        'balance_after_minor',
    ];

    protected function casts(): array
    {
        return [
            'direction' => LedgerEntryDirection::class,
            'amount_minor' => 'integer',
            'balance_after_minor' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Операция.
     *
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'transaction_id');
    }

    /**
     * Счёт.
     *
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'account_id');
    }
}
