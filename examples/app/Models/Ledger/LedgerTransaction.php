<?php

namespace App\Models\Ledger;

use App\Enums\Ledger\LedgerTransactionStatus;
use App\Enums\Ledger\LedgerTransactionType;
use App\Models\User\User;
use App\Repositories\Traits\Filterable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Операция журнала (шапка проводки).
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $idempotency_key
 * @property LedgerTransactionType $type
 * @property LedgerTransactionStatus $status
 * @property string $currency_code
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $reversed_transaction_id
 * @property int|null $parent_transaction_id
 * @property \Illuminate\Support\Carbon|null $expires_at
 */
class LedgerTransaction extends Model
{
    use Filterable;

    /** @use HasFactory<\Database\Factories\Ledger\LedgerTransactionFactory> */
    use HasFactory;

    protected $table = 'ledger_transactions';

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'type',
        'status',
        'currency_code',
        'source_type',
        'source_id',
        'reversed_transaction_id',
        'parent_transaction_id',
        'expires_at',
        'initiated_by',
        'actor_type',
        'description',
        'meta',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $transaction) {
            if (empty($transaction->uuid)) {
                $transaction->uuid = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => LedgerTransactionType::class,
            'status' => LedgerTransactionStatus::class,
            'expires_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * Проводки операции.
     *
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'transaction_id');
    }

    /**
     * Источник операции (order/payment/product_return).
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Инициатор операции.
     *
     * @return BelongsTo<User, $this>
     */
    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    /**
     * Сторнируемая операция.
     *
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'reversed_transaction_id');
    }

    /**
     * Родительская операция (для capture/release — hold).
     *
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'parent_transaction_id');
    }
}
