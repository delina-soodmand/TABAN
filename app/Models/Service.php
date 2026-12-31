<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Class Service
 *
 * @property int $id
 * @property int|null $service_category_id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $prep_instructions
 * @property int $duration_minutes
 * @property int $buffer_before_minutes
 * @property int $buffer_after_minutes
 * @property int $capacity_per_slot
 * @property float $price
 * @property float $deposit_amount
 * @property float|null $online_discount_percent
 * @property bool $requires_phone_call
 * @property bool $requires_extra_info_form
 * @property bool $requires_referral
 * @property bool $online_booking_enabled
 * @property int $booking_lead_time_minutes
 * @property int|null $cancellation_deadline_hours
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $deleted_at
 *
 * @property ServiceCategory|null $service_category
 * @property Collection|Appointment[] $appointments
 * @property Collection|FormTemplate[] $form_templates
 * @property Collection|ScheduleException[] $schedule_exceptions
 * @property Collection|Device[] $devices
 * @property Collection|WorkingHour[] $working_hours
 *
 * @package App\Models
 */
class Service extends Model
{
	use SoftDeletes;
	protected $table = 'services';

	protected $casts = [
		'service_category_id' => 'int',
		'duration_minutes' => 'int',
		'buffer_before_minutes' => 'int',
		'buffer_after_minutes' => 'int',
		'capacity_per_slot' => 'int',
		'price' => 'float',
		'deposit_amount' => 'float',
		'online_discount_percent' => 'float',
		'requires_phone_call' => 'bool',
		'requires_extra_info_form' => 'bool',
		'requires_referral' => 'bool',
		'online_booking_enabled' => 'bool',
		'booking_lead_time_minutes' => 'int',
		'cancellation_deadline_hours' => 'int',
		'is_active' => 'bool'
	];

	protected $fillable = [
		'service_category_id',
		'code',
		'name',
		'description',
		'prep_instructions',
		'duration_minutes',
		'buffer_before_minutes',
		'buffer_after_minutes',
		'capacity_per_slot',
		'price',
		'deposit_amount',
		'online_discount_percent',
		'requires_phone_call',
		'requires_extra_info_form',
		'requires_referral',
		'online_booking_enabled',
		'booking_lead_time_minutes',
		'cancellation_deadline_hours',
		'is_active'
	];

	public function service_category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(ServiceCategory::class);
	}

	public function appointments()
	{
		return $this->hasMany(Appointment::class);
	}

	public function form_templates()
	{
		return $this->hasMany(FormTemplate::class);
	}

	public function schedule_exceptions()
	{
		return $this->hasMany(ScheduleException::class);
	}

	public function devices(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
		return $this->belongsToMany(Device::class, 'service_device')
					->withPivot('capacity_override', 'is_default');
	}

	public function working_hours()
	{
		return $this->hasMany(WorkingHour::class);
	}
}
