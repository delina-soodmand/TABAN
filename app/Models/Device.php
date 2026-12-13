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
 * Class Device
 *
 * @property int $id
 * @property int|null $clinic_branch_id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property string|null $manufacturer
 * @property string|null $model
 * @property string|null $serial_number
 * @property int $capacity_per_slot
 * @property Carbon|null $commissioned_at
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $deleted_at
 *
 * @property ClinicBranch|null $clinic_branch
 * @property Collection|Appointment[] $appointments
 * @property Collection|DeviceMaintenanceRecord[] $device_maintenance_records
 * @property Collection|DeviceWarranty[] $device_warranties
 * @property Collection|ScheduleException[] $schedule_exceptions
 * @property Collection|Service[] $services
 * @property Collection|WorkingHour[] $working_hours
 *
 * @package App\Models
 */
class Device extends Model
{
	use SoftDeletes;
	protected $table = 'devices';

	protected $casts = [
		'clinic_branch_id' => 'int',
		'capacity_per_slot' => 'int',
		'commissioned_at' => 'datetime',
		'is_active' => 'bool'
	];

	protected $fillable = [
		'clinic_branch_id',
		'code',
		'name',
		'type',
		'manufacturer',
		'model',
		'serial_number',
		'capacity_per_slot',
		'commissioned_at',
		'is_active',
		'notes'
	];

	public function clinic_branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(ClinicBranch::class);
	}

	public function appointments()
	{
		return $this->hasMany(Appointment::class);
	}

	public function device_maintenance_records()
	{
		return $this->hasMany(DeviceMaintenanceRecord::class);
	}

	public function device_warranties()
	{
		return $this->hasMany(DeviceWarranty::class);
	}

	public function schedule_exceptions()
	{
		return $this->hasMany(ScheduleException::class);
	}

	public function services(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
		return $this->belongsToMany(Service::class, 'service_device')
					->withPivot('capacity_override', 'is_default');
	}

	public function working_hours()
	{
		return $this->hasMany(WorkingHour::class);
	}
}
