<?php

namespace App\Models\Finance;

use App\Models\Organization\Organization;
use App\Models\Store\Store;
use App\Models\User\User;
use Database\Factories\Finance\AcquiringResolutionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Разбор расхождения в сверке эквайринга: почему банк не вернул деньги
 * или вернул не столько.
 *
 * @property int $id
 * @property string $row_key
 * @property \Illuminate\Support\Carbon $sales_date
 * @property int|null $store_id
 * @property int|null $organization_id
 * @property string|null $merchant
 * @property string $reason
 * @property string|null $comment
 * @property int|null $user_id
 */
class AcquiringResolution extends Model
{
    /** @use HasFactory<AcquiringResolutionFactory> */
    use HasFactory;

    /** Причины разбора — коды как в интерфейсе сверки. */
    public const REASONS = ['next', 'refund', 'cb', 'hold', 'kassa', 'other'];

    protected static function newFactory(): AcquiringResolutionFactory
    {
        return AcquiringResolutionFactory::new();
    }

    protected $table = 'acquiring_resolutions';

    protected $fillable = [
        'row_key',
        'sales_date',
        'store_id',
        'organization_id',
        'merchant',
        'reason',
        'comment',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'sales_date' => 'date',
            'store_id' => 'integer',
            'organization_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
