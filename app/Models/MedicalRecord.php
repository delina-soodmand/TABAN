<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class MedicalRecord
 *
 * @property int $id
 * @property int $patient_id
 * @property int|null $appointment_id
 * @property int|null $created_by_staff_user_id
 * @property string $record_type
 * @property string $title
 * @property string|null $content
 * @property Carbon|null $recorded_at
 * @property bool $is_visible_to_patient
 * @property Carbon|null $published_at
 * @property int|null $published_by_staff_user_id
 * @property Carbon|null $images_ready_at
 * @property Carbon|null $report_ready_at
 * @property Carbon|null $download_expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Appointment|null $appointment
 * @property StaffUser|null $staff_user
 * @property StaffUser|null $published_by_staff_user
 * @property Patient $patient
 * @property Collection|MedicalRecordFile[] $medical_record_files
 *
 * @package App\Models
 */
class MedicalRecord extends Model
{
	protected $table = 'medical_records';

	protected $casts = [
		'patient_id' => 'int',
		'appointment_id' => 'int',
		'created_by_staff_user_id' => 'int',
		'recorded_at' => 'datetime',
		'is_visible_to_patient' => 'bool',
		'published_at' => 'datetime',
		'published_by_staff_user_id' => 'int',
		'images_ready_at' => 'datetime',
		'report_ready_at' => 'datetime',
		'download_expires_at' => 'datetime'
	];

	protected $fillable = [
		'patient_id',
		'appointment_id',
		'created_by_staff_user_id',
		'record_type',
		'title',
		'content',
		'recorded_at',
		'is_visible_to_patient',
		'published_at',
		'published_by_staff_user_id',
		'images_ready_at',
		'report_ready_at',
		'download_expires_at'
	];

	public function appointment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Appointment::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'created_by_staff_user_id');
	}

	public function published_by_staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'published_by_staff_user_id');
	}

	public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Patient::class);
	}

	public function medical_record_files()
	{
		return $this->hasMany(MedicalRecordFile::class);
	}
}
