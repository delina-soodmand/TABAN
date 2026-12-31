<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class AuditLog
 *
 * @property int $id
 * @property int|null $staff_user_id
 * @property int|null $patient_id
 * @property string $action
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array|null $old_values
 * @property array|null $new_values
 * @property Carbon $created_at
 *
 * @property StaffUser|null $staff_user
 * @property Patient|null $patient
 *
 * @package App\Models
 */
class AuditLog extends Model
{
	protected $table = 'audit_logs';
	public $timestamps = false;

	protected $casts = [
		'staff_user_id' => 'int',
		'patient_id' => 'int',
		'auditable_id' => 'int',
		'old_values' => 'json',
		'new_values' => 'json'
	];

	protected $fillable = [
		'staff_user_id',
		'patient_id',
		'action',
		'auditable_type',
		'auditable_id',
		'ip_address',
		'user_agent',
		'old_values',
		'new_values'
	];

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class);
	}

	public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Patient::class);
	}
}
