<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ScheduleException
 *
 * @property int $id
 * @property int|null $clinic_branch_id
 * @property int|null $service_id
 * @property int|null $device_id
 * @property int|null $doctor_profile_id
 * @property Carbon $exception_date
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property string $type
 * @property string|null $reason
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
class ScheduleException extends Model
{
	protected $table = 'schedule_exceptions';

	protected $casts = [
		'clinic_branch_id' => 'int',
		'service_id' => 'int',
		'device_id' => 'int',
		'doctor_profile_id' => 'int',
		'exception_date' => 'datetime',
		'starts_at' => 'datetime',
		'ends_at' => 'datetime'
	];

	protected $fillable = [
		'clinic_branch_id',
		'service_id',
		'device_id',
		'doctor_profile_id',
		'exception_date',
		'starts_at',
		'ends_at',
		'type',
		'reason'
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
