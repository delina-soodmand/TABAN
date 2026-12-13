<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class DoctorProfile
 *
 * @property int $id
 * @property int $staff_user_id
 * @property string|null $medical_council_code
 * @property string|null $specialty
 * @property string|null $degree
 * @property string|null $bio
 * @property bool $is_bookable
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property StaffUser $staff_user
 * @property Collection|Appointment[] $appointments
 * @property Collection|ScheduleException[] $schedule_exceptions
 * @property Collection|WorkingHour[] $working_hours
 *
 * @package App\Models
 */
class DoctorProfile extends Model
{
	protected $table = 'doctor_profiles';

	protected $casts = [
		'staff_user_id' => 'int',
		'is_bookable' => 'bool'
	];

	protected $fillable = [
		'staff_user_id',
		'medical_council_code',
		'specialty',
		'degree',
		'bio',
		'is_bookable'
	];

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class);
	}

	public function appointments()
	{
		return $this->hasMany(Appointment::class);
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
