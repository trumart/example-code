<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ключ идемпотентности денежной операции.
 *
 * @property string $key
 * @property string $operation
 * @property string|null $request_hash
 * @property string $status
 * @property int|null $transaction_id
 * @property array<string, mixed>|null $response
 */
class LedgerIdempotencyKey extends Model
{
    protected $table = 'ledger_idempotency_keys';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public const UPDATED_AT = null;

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'key',
        'operation',
        'request_hash',
        'status',
        'transaction_id',
        'response',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'response' => 'array',
            'expires_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Проведённая операция.
     *
     * @return BelongsTo<LedgerTransaction, $this>
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(LedgerTransaction::class, 'transaction_id');
    }
}
