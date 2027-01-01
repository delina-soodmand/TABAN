<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\AppointmentStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class Appointment
 *
 * @property int $id
 * @property string $booking_code
 * @property int $patient_id
 * @property int|null $patient_insurance_id
 * @property int $service_id
 * @property int|null $clinic_branch_id
 * @property int|null $doctor_profile_id
 * @property int|null $device_id
 * @property int|null $cancellation_policy_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property AppointmentStatus $status
 * @property string $priority
 * @property string $booking_source
 * @property bool $phone_call_completed
 * @property Carbon|null $phone_call_completed_at
 * @property float $service_price_snapshot
 * @property float $discount_percent
 * @property float $discount_amount
 * @property string|null $discount_source
 * @property float $insurance_share_amount
 * @property float $final_price_snapshot
 * @property string $currency
 * @property float $deposit_snapshot
 * @property string|null $patient_note
 * @property string|null $referral_tracking_code
 * @property string|null $referring_doctor_name
 * @property string|null $referral_file_path
 * @property bool $is_emergency_slot
 * @property string|null $idempotency_key
 * @property string|null $staff_note
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $checked_in_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by_staff_user_id
 * @property string|null $cancellation_reason
 * @property Carbon|null $hold_expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property CancellationPolicy|null $cancellation_policy
 * @property StaffUser|null $staff_user
 * @property PatientInsurance|null $patient_insurance
 * @property ClinicBranch|null $clinic_branch
 * @property Device|null $device
 * @property DoctorProfile|null $doctor_profile
 * @property Patient $patient
 * @property Service $service
 * @property Collection|AppointmentFormAnswer[] $appointment_form_answers
 * @property Collection|AppointmentStatusHistory[] $appointment_status_histories
 * @property Collection|MedicalRecord[] $medical_records
 * @property Collection|NotificationLog[] $notification_logs
 * @property Collection|Payment[] $payments
 *
 * @package App\Models
 */
class Appointment extends Model
{
	protected $table = 'appointments';

	protected $casts = [
		'status' => AppointmentStatus::class,
		'patient_id' => 'int',
		'patient_insurance_id' => 'int',
		'service_id' => 'int',
		'clinic_branch_id' => 'int',
		'doctor_profile_id' => 'int',
		'device_id' => 'int',
		'cancellation_policy_id' => 'int',
		'starts_at' => 'datetime',
		'ends_at' => 'datetime',
		'phone_call_completed' => 'bool',
		'phone_call_completed_at' => 'datetime',
		'service_price_snapshot' => 'float',
		'discount_percent' => 'float',
		'discount_amount' => 'float',
		'insurance_share_amount' => 'float',
		'final_price_snapshot' => 'float',
		'deposit_snapshot' => 'float',
		'confirmed_at' => 'datetime',
		'checked_in_at' => 'datetime',
		'completed_at' => 'datetime',
		'cancelled_at' => 'datetime',
		'cancelled_by_staff_user_id' => 'int',
		'hold_expires_at' => 'datetime',
		'is_emergency_slot' => 'bool'
	];

	protected $fillable = [
		'booking_code',
		'patient_id',
		'patient_insurance_id',
		'service_id',
		'clinic_branch_id',
		'doctor_profile_id',
		'device_id',
		'cancellation_policy_id',
		'starts_at',
		'ends_at',
		'status',
		'priority',
		'booking_source',
		'phone_call_completed',
		'phone_call_completed_at',
		'service_price_snapshot',
		'discount_percent',
		'discount_amount',
		'discount_source',
		'insurance_share_amount',
		'final_price_snapshot',
		'currency',
		'deposit_snapshot',
		'patient_note',
		'referral_tracking_code',
		'referring_doctor_name',
		'referral_file_path',
		'is_emergency_slot',
		'idempotency_key',
		'staff_note',
		'confirmed_at',
		'checked_in_at',
		'completed_at',
		'cancelled_at',
		'cancelled_by_staff_user_id',
		'cancellation_reason',
		'hold_expires_at'
	];

	public function cancellation_policy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(CancellationPolicy::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'cancelled_by_staff_user_id');
	}

	public function patient_insurance(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(PatientInsurance::class, 'patient_insurance_id');
	}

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

	public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Patient::class);
	}

	public function service(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Service::class);
	}

	public function appointment_form_answers()
	{
		return $this->hasMany(AppointmentFormAnswer::class);
	}

	public function appointment_status_histories()
	{
		return $this->hasMany(AppointmentStatusHistory::class);
	}

	public function medical_records()
	{
		return $this->hasMany(MedicalRecord::class);
	}

	public function notification_logs()
	{
		return $this->hasMany(NotificationLog::class);
	}

	public function payments()
	{
		return $this->hasMany(Payment::class);
	}
}
