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
 * Class Patient
 * 
 * @property int $id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $national_code
 * @property string $phone
 * @property string|null $email
 * @property Carbon|null $birth_date
 * @property string $gender
 * @property string|null $landline
 * @property string|null $province
 * @property string|null $city
 * @property string|null $address
 * @property string|null $general_notes
 * @property Carbon|null $phone_verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $deleted_at
 * 
 * @property Collection|Appointment[] $appointments
 * @property Collection|MedicalRecord[] $medical_records
 * @property Collection|NotificationLog[] $notification_logs
 * @property Collection|PatientInsurance[] $patient_insurances
 *
 * @package App\Models
 */
class Patient extends Model
{
	use SoftDeletes;
	protected $table = 'patients';

	protected $casts = [
		'birth_date' => 'datetime',
		'phone_verified_at' => 'datetime'
	];

	protected $fillable = [
		'first_name',
		'last_name',
		'national_code',
		'phone',
		'email',
		'birth_date',
		'gender',
		'landline',
		'province',
		'city',
		'address',
		'general_notes',
		'phone_verified_at'
	];

	public function appointments()
	{
		return $this->hasMany(Appointment::class);
	}

	public function medical_records()
	{
		return $this->hasMany(MedicalRecord::class);
	}

	public function notification_logs()
	{
		return $this->hasMany(NotificationLog::class);
	}

	public function patient_insurances()
	{
		return $this->hasMany(PatientInsurance::class);
	}
}
