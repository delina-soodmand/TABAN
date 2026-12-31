<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\PaymentStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Payment
 *
 * @property int $id
 * @property int $appointment_id
 * @property string|null $gateway
 * @property string|null $gateway_transaction_id
 * @property string|null $authority
 * @property string|null $ref_id
 * @property string|null $idempotency_key
 * @property float $amount
 * @property string $currency
 * @property string $type
 * @property string $payment_method
 * @property PaymentStatus $status
 * @property Carbon|null $paid_at
 * @property int|null $recorded_by_staff_user_id
 * @property array|null $gateway_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Appointment $appointment
 * @property StaffUser|null $recorded_by_staff_user
 * @property Collection|Refund[] $refunds
 *
 * @package App\Models
 */
class Payment extends Model
{
	protected $table = 'payments';

	protected $casts = [
		'status' => PaymentStatus::class,
		'appointment_id' => 'int',
		'amount' => 'float',
		'paid_at' => 'datetime',
		'recorded_by_staff_user_id' => 'int',
		'gateway_response' => 'json'
	];

	protected $fillable = [
		'appointment_id',
		'gateway',
		'gateway_transaction_id',
		'authority',
		'ref_id',
		'idempotency_key',
		'amount',
		'currency',
		'type',
		'payment_method',
		'status',
		'paid_at',
		'recorded_by_staff_user_id',
		'gateway_response'
	];

	public function appointment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Appointment::class);
	}

	public function recorded_by_staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'recorded_by_staff_user_id');
	}

	public function refunds()
	{
		return $this->hasMany(Refund::class);
	}
}
