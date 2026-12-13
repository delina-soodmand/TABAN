<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class CancellationPolicy
 * 
 * @property int $id
 * @property string $name
 * @property int $free_cancellation_before_hours
 * @property string $refund_type
 * @property float $refund_value
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * 
 * @property Collection|Appointment[] $appointments
 *
 * @package App\Models
 */
class CancellationPolicy extends Model
{
	protected $table = 'cancellation_policies';

	protected $casts = [
		'free_cancellation_before_hours' => 'int',
		'refund_value' => 'float',
		'is_active' => 'bool'
	];

	protected $fillable = [
		'name',
		'free_cancellation_before_hours',
		'refund_type',
		'refund_value',
		'is_active'
	];

	public function appointments()
	{
		return $this->hasMany(Appointment::class);
	}
}
