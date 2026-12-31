<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class DiscountRedemption
 *
 * Table: discount_redemptions
 * Migration: 2026_01_02_000003_create_discounts_and_coupons_tables
 *
 * The table has no created_at / updated_at columns, only redeemed_at.
 *
 * @property int $id
 * @property int $discount_id
 * @property int $appointment_id
 * @property int $patient_id
 * @property float $discount_amount
 * @property Carbon $redeemed_at
 *
 * @property Discount $discount
 * @property Appointment $appointment
 * @property Patient $patient
 *
 * @package App\Models
 */
class DiscountRedemption extends Model
{
    protected $table = 'discount_redemptions';

    public $timestamps = false;

    protected $casts = [
        'discount_id' => 'int',
        'appointment_id' => 'int',
        'patient_id' => 'int',
        'discount_amount' => 'float',
        'redeemed_at' => 'datetime',
    ];

    protected $fillable = [
        'discount_id',
        'appointment_id',
        'patient_id',
        'discount_amount',
        'redeemed_at',
    ];

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }
}
