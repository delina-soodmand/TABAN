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
 * @property float $amount
 * @property string $currency
 * @property string $type
 * @property PaymentStatus $status
 * @property Carbon|null $paid_at
 * @property array|null $gateway_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Appointment $appointment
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
		'gateway_response' => 'json'
	];

	protected $fillable = [
		'appointment_id',
		'gateway',
		'gateway_transaction_id',
		'authority',
		'amount',
		'currency',
		'type',
		'status',
		'paid_at',
		'gateway_response'
	];

	public function appointment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Appointment::class);
	}

	public function refunds()
	{
		return $this->hasMany(Refund::class);
	}
}
