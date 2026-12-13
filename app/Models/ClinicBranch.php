<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ClinicBranch
 * 
 * @property int $id
 * @property string $name
 * @property string $code
 * @property string|null $phone
 * @property string|null $address
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * 
 * @property Collection|Appointment[] $appointments
 * @property Collection|Device[] $devices
 * @property Collection|ScheduleException[] $schedule_exceptions
 * @property Collection|WorkingHour[] $working_hours
 *
 * @package App\Models
 */
class ClinicBranch extends Model
{
	protected $table = 'clinic_branches';

	protected $casts = [
		'is_active' => 'bool'
	];

	protected $fillable = [
		'name',
		'code',
		'phone',
		'address',
		'is_active'
	];

	public function appointments()
	{
		return $this->hasMany(Appointment::class);
	}

	public function devices()
	{
		return $this->hasMany(Device::class);
	}

	public function schedule_exceptions()
	{
		return $this->hasMany(ScheduleException::class);
	}

	public function working_hours()
	{
		return $this->hasMany(WorkingHour::class);
	}
}
