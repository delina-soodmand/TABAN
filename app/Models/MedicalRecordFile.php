<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class MedicalRecordFile
 *
 * @property int $id
 * @property int $medical_record_id
 * @property string $disk
 * @property string $file_path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int|null $file_size
 * @property string $file_category
 * @property string|null $dicom_study_uid
 * @property string|null $dicom_series_uid
 * @property string|null $checksum
 * @property int|null $uploaded_by_staff_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property MedicalRecord $medical_record
 * @property StaffUser|null $staff_user
 *
 * @package App\Models
 */
class MedicalRecordFile extends Model
{
	protected $table = 'medical_record_files';

	protected $casts = [
		'medical_record_id' => 'int',
		'file_size' => 'int',
		'uploaded_by_staff_user_id' => 'int'
	];

	protected $fillable = [
		'medical_record_id',
		'disk',
		'file_path',
		'original_name',
		'mime_type',
		'file_size',
		'file_category',
		'dicom_study_uid',
		'dicom_series_uid',
		'checksum',
		'uploaded_by_staff_user_id'
	];

	public function medical_record(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(MedicalRecord::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'uploaded_by_staff_user_id');
	}
}
