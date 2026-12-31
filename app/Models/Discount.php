<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Class Discount
 *
 * Table: discounts
 * Migration: 2026_01_02_000003_create_discounts_and_coupons_tables
 *
 * @property int $id
 * @property string $name
 * @property string|null $code
 * @property string $applies_to
 * @property string $discount_type
 * @property float $value
 * @property float|null $max_discount_amount
 * @property float|null $min_order_amount
 * @property int|null $service_category_id
 * @property int|null $service_id
 * @property int|null $usage_limit
 * @property int|null $per_patient_limit
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property ServiceCategory|null $service_category
 * @property Service|null $service
 * @property Collection|DiscountRedemption[] $redemptions
 *
 * @package App\Models
 */
class Discount extends Model
{
    protected $table = 'discounts';

    protected $casts = [
        'value' => 'float',
        'max_discount_amount' => 'float',
        'min_order_amount' => 'float',
        'service_category_id' => 'int',
        'service_id' => 'int',
        'usage_limit' => 'int',
        'per_patient_limit' => 'int',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'is_active' => 'bool',
    ];

    protected $fillable = [
        'name',
        'code',
        'applies_to',
        'discount_type',
        'value',
        'max_discount_amount',
        'min_order_amount',
        'service_category_id',
        'service_id',
        'usage_limit',
        'per_patient_limit',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    public function service_category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function redemptions(): HasMany
    {
        return $this->hasMany(DiscountRedemption::class);
    }
}
