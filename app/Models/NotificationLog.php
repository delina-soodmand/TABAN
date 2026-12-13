<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\NotificationStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class NotificationLog
 *
 * @property int $id
 * @property int|null $patient_id
 * @property int|null $staff_user_id
 * @property int|null $appointment_id
 * @property int|null $notification_template_id
 * @property string $channel
 * @property string $recipient
 * @property string $message
 * @property NotificationStatus $status
 * @property string|null $provider_message_id
 * @property string|null $error_message
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Appointment|null $appointment
 * @property NotificationTemplate|null $notification_template
 * @property Patient|null $patient
 * @property StaffUser|null $staff_user
 *
 * @package App\Models
 */
class NotificationLog extends Model
{
	protected $table = 'notification_logs';

	protected $casts = [
		'status' => NotificationStatus::class,
		'patient_id' => 'int',
		'staff_user_id' => 'int',
		'appointment_id' => 'int',
		'notification_template_id' => 'int',
		'sent_at' => 'datetime',
		'delivered_at' => 'datetime'
	];

	protected $fillable = [
		'patient_id',
		'staff_user_id',
		'appointment_id',
		'notification_template_id',
		'channel',
		'recipient',
		'message',
		'status',
		'provider_message_id',
		'error_message',
		'sent_at',
		'delivered_at'
	];

	public function appointment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Appointment::class);
	}

	public function notification_template(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(NotificationTemplate::class);
	}

	public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Patient::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class);
	}
}
