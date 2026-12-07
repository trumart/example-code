<?php

namespace App\Models\Finance;

use App\Models\User\User;
use Database\Factories\Finance\AcquiringMatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ручное сопоставление оплат картой с операциями банка внутри строки сверки.
 *
 * @property int $id
 * @property string $row_key
 * @property \Illuminate\Support\Carbon $sales_date
 * @property list<int> $payment_ids
 * @property list<int> $finance_ids
 * @property int|null $user_id
 */
class AcquiringMatch extends Model
{
    /** @use HasFactory<AcquiringMatchFactory> */
    use HasFactory;

    protected static function newFactory(): AcquiringMatchFactory
    {
        return AcquiringMatchFactory::new();
    }

    protected $table = 'acquiring_matches';

    protected $fillable = [
        'row_key',
        'sales_date',
        'payment_ids',
        'finance_ids',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'sales_date' => 'date',
            'payment_ids' => 'array',
            'finance_ids' => 'array',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
