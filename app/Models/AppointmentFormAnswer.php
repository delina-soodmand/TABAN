<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class AppointmentFormAnswer
 *
 * @property int $id
 * @property int $appointment_id
 * @property int $form_question_id
 * @property string|null $answer
 * @property int|null $filled_by_staff_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Appointment $appointment
 * @property StaffUser|null $staff_user
 * @property FormQuestion $form_question
 *
 * @package App\Models
 */
class AppointmentFormAnswer extends Model
{
	protected $table = 'appointment_form_answers';

	protected $casts = [
		'appointment_id' => 'int',
		'form_question_id' => 'int',
		'filled_by_staff_user_id' => 'int'
	];

	protected $fillable = [
		'appointment_id',
		'form_question_id',
		'answer',
		'filled_by_staff_user_id'
	];

	public function appointment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Appointment::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'filled_by_staff_user_id');
	}

	public function form_question(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(FormQuestion::class);
	}
}
