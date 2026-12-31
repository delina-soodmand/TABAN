<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Class ContactMessage
 *
 * Table: contact_messages
 * Migration: 2026_01_02_000004_create_blog_posts_and_contact_messages_tables
 *
 * @property int $id
 * @property int|null $clinic_branch_id
 * @property string $name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $subject
 * @property string $message
 * @property string $status
 * @property int|null $handled_by_staff_user_id
 * @property string|null $staff_note
 * @property Carbon|null $replied_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property ClinicBranch|null $clinic_branch
 * @property StaffUser|null $handled_by_staff_user
 *
 * @package App\Models
 */
class ContactMessage extends Model
{
    protected $table = 'contact_messages';

    protected $casts = [
        'clinic_branch_id' => 'int',
        'handled_by_staff_user_id' => 'int',
        'replied_at' => 'datetime',
    ];

    protected $fillable = [
        'clinic_branch_id',
        'name',
        'phone',
        'email',
        'subject',
        'message',
        'status',
        'handled_by_staff_user_id',
        'staff_note',
        'replied_at',
    ];

    public function clinic_branch(): BelongsTo
    {
        return $this->belongsTo(ClinicBranch::class);
    }

    public function handled_by_staff_user(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'handled_by_staff_user_id');
    }
}
