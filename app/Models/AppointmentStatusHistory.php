<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\AppointmentStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class AppointmentStatusHistory
 *
 * @property int $id
 * @property int $appointment_id
 * @property AppointmentStatus|null $old_status
 * @property AppointmentStatus $new_status
 * @property int|null $changed_by_staff_user_id
 * @property string|null $note
 * @property Carbon $created_at
 *
 * @property Appointment $appointment
 * @property StaffUser|null $staff_user
 *
 * @package App\Models
 */
class AppointmentStatusHistory extends Model
{
	protected $table = 'appointment_status_histories';
	public $timestamps = false;

	protected $casts = [
		'old_status' => AppointmentStatus::class,
		'new_status' => AppointmentStatus::class,
		'appointment_id' => 'int',
		'changed_by_staff_user_id' => 'int'
	];

	protected $fillable = [
		'appointment_id',
		'old_status',
		'new_status',
		'changed_by_staff_user_id',
		'note'
	];

	public function appointment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Appointment::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'changed_by_staff_user_id');
	}
}
