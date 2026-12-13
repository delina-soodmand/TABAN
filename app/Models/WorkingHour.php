<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class WorkingHour
 *
 * @property int $id
 * @property int|null $clinic_branch_id
 * @property int|null $service_id
 * @property int|null $device_id
 * @property int|null $doctor_profile_id
 * @property int $weekday
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property ClinicBranch|null $clinic_branch
 * @property Device|null $device
 * @property DoctorProfile|null $doctor_profile
 * @property Service|null $service
 *
 * @package App\Models
 */
class WorkingHour extends Model
{
	protected $table = 'working_hours';

	protected $casts = [
		'clinic_branch_id' => 'int',
		'service_id' => 'int',
		'device_id' => 'int',
		'doctor_profile_id' => 'int',
		'weekday' => 'int',
		'starts_at' => 'datetime',
		'ends_at' => 'datetime',
		'is_active' => 'bool'
	];

	protected $fillable = [
		'clinic_branch_id',
		'service_id',
		'device_id',
		'doctor_profile_id',
		'weekday',
		'starts_at',
		'ends_at',
		'is_active'
	];

	public function clinic_branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(ClinicBranch::class);
	}

	public function device(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Device::class);
	}

	public function doctor_profile(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(DoctorProfile::class);
	}

	public function service(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Service::class);
	}
}
