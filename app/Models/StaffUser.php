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
 * Class StaffUser
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string $phone
 * @property Carbon|null $phone_verified_at
 * @property string $password
 * @property bool $is_active
 * @property Carbon|null $last_login_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $deleted_at
 *
 * @property Collection|AppointmentFormAnswer[] $appointment_form_answers
 * @property Collection|AppointmentStatusHistory[] $appointment_status_histories
 * @property Collection|Appointment[] $appointments
 * @property Collection|AuditLog[] $audit_logs
 * @property Collection|DeviceMaintenanceRecord[] $device_maintenance_records
 * @property DoctorProfile|null $doctor_profile
 * @property Collection|MedicalRecordFile[] $medical_record_files
 * @property Collection|MedicalRecord[] $medical_records
 * @property Collection|NotificationLog[] $notification_logs
 * @property Collection|Role[] $roles
 *
 * @package App\Models
 */
class StaffUser extends Model
{
	use SoftDeletes;
	protected $table = 'staff_users';

	protected $casts = [
		'phone_verified_at' => 'datetime',
		'is_active' => 'bool',
		'last_login_at' => 'datetime'
	];

	protected $hidden = [
		'password',
		'remember_token'
	];

	protected $fillable = [
		'name',
		'email',
		'phone',
		'phone_verified_at',
		'password',
		'is_active',
		'last_login_at',
		'remember_token'
	];

	public function appointment_form_answers()
	{
		return $this->hasMany(AppointmentFormAnswer::class, 'filled_by_staff_user_id');
	}

	public function appointment_status_histories()
	{
		return $this->hasMany(AppointmentStatusHistory::class, 'changed_by_staff_user_id');
	}

	public function appointments()
	{
		return $this->hasMany(Appointment::class, 'cancelled_by_staff_user_id');
	}

	public function audit_logs()
	{
		return $this->hasMany(AuditLog::class);
	}

	public function device_maintenance_records()
	{
		return $this->hasMany(DeviceMaintenanceRecord::class, 'created_by_staff_user_id');
	}

	public function doctor_profile()
	{
		return $this->hasOne(DoctorProfile::class);
	}

	public function medical_record_files()
	{
		return $this->hasMany(MedicalRecordFile::class, 'uploaded_by_staff_user_id');
	}

	public function medical_records()
	{
		return $this->hasMany(MedicalRecord::class, 'created_by_staff_user_id');
	}

	public function notification_logs()
	{
		return $this->hasMany(NotificationLog::class);
	}

	public function roles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
		return $this->belongsToMany(Role::class);
	}
}
