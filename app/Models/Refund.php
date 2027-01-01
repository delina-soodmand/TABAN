<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\RefundStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Refund
 *
 * @property int $id
 * @property int $payment_id
 * @property float $amount
 * @property string|null $gateway_refund_id
 * @property RefundStatus $status
 * @property string|null $reason
 * @property string|null $request_token
 * @property Carbon|null $processed_at
 * @property array|null $gateway_response
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Payment $payment
 *
 * @package App\Models
 */
class Refund extends Model
{
	protected $table = 'refunds';

	protected $casts = [
		'status' => RefundStatus::class,
		'payment_id' => 'int',
		// Amounts are stored in integer Rials (refunds.amount decimal(14,2));
		// decimal:0 keeps exact integer precision without float drift.
		'amount' => 'decimal:0',
		'processed_at' => 'datetime',
		'gateway_response' => 'json'
	];

	protected $fillable = [
		'payment_id',
		'amount',
		'gateway_refund_id',
		'status',
		'reason',
		'request_token',
		'processed_at',
		'gateway_response'
	];

	public function payment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Payment::class);
	}
}
