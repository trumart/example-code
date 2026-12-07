<?php

namespace App\Models\Ledger;

use App\Enums\Ledger\LedgerAccountKind;
use App\Enums\Ledger\LedgerAccountStatus;
use App\Repositories\Traits\Filterable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Str;

/**
 * Счёт в журнале двойной записи. Баланс = Σcredit − Σdebit (в копейках).
 *
 * @property int $id
 * @property string $uuid
 * @property string|null $owner_type
 * @property int|null $owner_id
 * @property LedgerAccountKind $kind
 * @property string $currency_code
 * @property int $balance_minor
 * @property int $credit_limit_minor
 * @property int|null $max_balance_minor
 * @property bool $is_system
 * @property LedgerAccountStatus $status
 */
class LedgerAccount extends Model
{
    use Filterable;

    /** @use HasFactory<\Database\Factories\Ledger\LedgerAccountFactory> */
    use HasFactory;

    protected $table = 'ledger_accounts';

    protected $fillable = [
        'uuid',
        'owner_type',
        'owner_id',
        'kind',
        'currency_code',
        'balance_minor',
        'credit_limit_minor',
        'max_balance_minor',
        'is_system',
        'status',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $account) {
            if (empty($account->uuid)) {
                $account->uuid = (string) Str::uuid();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => LedgerAccountKind::class,
            'status' => LedgerAccountStatus::class,
            'balance_minor' => 'integer',
            'credit_limit_minor' => 'integer',
            'max_balance_minor' => 'integer',
            'is_system' => 'boolean',
        ];
    }

    /**
     * Владелец счёта (user/company) или null для системных.
     *
     * @return MorphTo<Model, $this>
     */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Проводки по счёту.
     *
     * @return HasMany<LedgerEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'account_id');
    }

    /**
     * Максимально доступная к списанию сумма с учётом овердрафта (копейки).
     */
    public function availableToSpendMinor(): int
    {
        return $this->balance_minor + $this->credit_limit_minor;
    }

    /**
     * Баланс в рублях (для отображения).
     *
     * @return Attribute<float, never>
     */
    protected function balance(): Attribute
    {
        return Attribute::make(
            get: fn (): float => $this->balance_minor / 100,
        );
    }
}
