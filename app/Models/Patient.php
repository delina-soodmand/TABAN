<?php

/**
 * Created by Reliese Model.
 * Phase 0: made Authenticatable (guard: patient) + HasApiTokens + new columns.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Class Patient
 *
 * @property int $id
 * @property string|null $patient_code
 * @property string $first_name
 * @property string $last_name
 * @property string|null $national_code
 * @property bool $is_foreign
 * @property string|null $passport_number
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
 * @property int|null $created_by_staff_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $deleted_at
 *
 * @property StaffUser|null $created_by_staff_user
 * @property Collection|Appointment[] $appointments
 * @property Collection|MedicalRecord[] $medical_records
 * @property Collection|NotificationLog[] $notification_logs
 * @property Collection|PatientInsurance[] $patient_insurances
 *
 * @package App\Models
 */
class Patient extends Authenticatable
{
	use SoftDeletes, HasApiTokens;

	protected $table = 'patients';

	// Guard used for the patient panel sessions (see config/auth.php).
	protected $guard = 'patient';

	// The patients table has no remember_token column, so "remember me" is disabled.
	protected $rememberTokenName = '';

	protected $casts = [
		'birth_date' => 'datetime',
		'phone_verified_at' => 'datetime',
		'created_by_staff_user_id' => 'int',
		'is_foreign' => 'bool'
	];

	protected $fillable = [
		'patient_code',
		'first_name',
		'last_name',
		'national_code',
		'is_foreign',
		'passport_number',
		'phone',
		'email',
		'birth_date',
		'gender',
		'landline',
		'province',
		'city',
		'address',
		'general_notes',
		'phone_verified_at',
		'created_by_staff_user_id'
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

	public function created_by_staff_user(): BelongsTo
	{
		return $this->belongsTo(StaffUser::class, 'created_by_staff_user_id');
	}
}
