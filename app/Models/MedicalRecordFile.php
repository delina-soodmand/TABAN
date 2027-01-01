<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Class MedicalRecordFile
 *
 * Two-stage visibility (L-01/L-02):
 *   - file_category: 'image' | 'report' | 'other'
 *   - publication_status: 'draft' | 'published'
 *
 * A file uploaded for a medical record starts as 'draft' and is NEVER visible
 * to the patient portal until the matching stage publishes it:
 *   - stage 1 (markImagesReady) publishes ONLY file_category = 'image'
 *   - stage 2 (markReportReady) publishes file_category IN ('report', 'other')
 *
 * @property int $id
 * @property int $medical_record_id
 * @property string $disk
 * @property string $file_path
 * @property string $original_name
 * @property string|null $mime_type
 * @property int|null $file_size
 * @property string $file_category
 * @property string $publication_status
 * @property Carbon|null $published_at
 * @property int|null $published_by_staff_user_id
 * @property string|null $dicom_study_uid
 * @property string|null $dicom_series_uid
 * @property string|null $checksum
 * @property int|null $uploaded_by_staff_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property MedicalRecord $medical_record
 * @property StaffUser|null $staff_user
 * @property StaffUser|null $published_by_staff_user
 *
 * @package App\Models
 */
class MedicalRecordFile extends Model
{
    public const CATEGORY_IMAGE = 'image';
    public const CATEGORY_REPORT = 'report';
    public const CATEGORY_OTHER = 'other';

    /** @var array<int, string> */
    public const CATEGORIES = [
        self::CATEGORY_IMAGE,
        self::CATEGORY_REPORT,
        self::CATEGORY_OTHER,
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    /** @var array<int, string> */
    public const PUBLICATION_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PUBLISHED,
    ];

    protected $table = 'medical_record_files';

    protected $casts = [
        'medical_record_id' => 'int',
        'file_size' => 'int',
        'published_at' => 'datetime',
        'published_by_staff_user_id' => 'int',
        'uploaded_by_staff_user_id' => 'int',
    ];

    protected $fillable = [
        'medical_record_id',
        'disk',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'file_category',
        'publication_status',
        'published_at',
        'published_by_staff_user_id',
        'dicom_study_uid',
        'dicom_series_uid',
        'checksum',
        'uploaded_by_staff_user_id',
    ];

    protected $attributes = [
        'file_category' => self::CATEGORY_REPORT,
        'publication_status' => self::STATUS_DRAFT,
    ];

    public function isPublished(): bool
    {
        return (string) $this->publication_status === self::STATUS_PUBLISHED;
    }

    public function isDraft(): bool
    {
        return ! $this->isPublished();
    }

    public function isImage(): bool
    {
        return (string) $this->file_category === self::CATEGORY_IMAGE;
    }

    /**
     * Only files that passed their workflow stage may ever reach the patient portal.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publication_status', self::STATUS_PUBLISHED);
    }

    public function medical_record(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'uploaded_by_staff_user_id');
    }

    public function published_by_staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'published_by_staff_user_id');
    }
}
