<?php

/**
 * Created by Reliese Model.
 * Phase 0: made Authenticatable (guard: staff) + HasApiTokens + role/permission helpers.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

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
class StaffUser extends Authenticatable
{
	use SoftDeletes, HasApiTokens;

	protected $table = 'staff_users';

	// Guard used for the admin/staff panel sessions (see config/auth.php).
	protected $guard = 'staff';

	protected $casts = [
		'phone_verified_at' => 'datetime',
		'is_active' => 'bool',
		'last_login_at' => 'datetime',
		'password' => 'hashed'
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

	public function roles(): BelongsToMany
	{
		return $this->belongsToMany(Role::class);
	}

	/**
	 * Does this staff user have at least one of the given role names?
	 *
	 * Example: $user->hasRole('admin') or $user->hasRole('clinic_manager', 'receptionist')
	 */
	public function hasRole(string ...$names): bool
	{
		$names = array_values(array_filter(array_map('trim', $names), static fn (string $name): bool => $name !== ''));

		if ($names === []) {
			return false;
		}

		return $this->roles()->whereIn('roles.name', $names)->exists();
	}

	/**
	 * Does this staff user have the given permission?
	 *
	 * The "admin" role always has every permission, regardless of the rows
	 * attached to it in permission_role (see database/seeders/RolePermissionSeeder.php).
	 */
	public function hasPermission(string $name): bool
	{
		$name = trim($name);

		if ($name === '') {
			return false;
		}

		if ($this->hasRole('admin')) {
			return true;
		}

		return $this->roles()
			->whereHas('permissions', function ($query) use ($name): void {
				$query->where('permissions.name', $name);
			})
			->exists();
	}
}
