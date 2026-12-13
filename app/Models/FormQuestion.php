<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class FormQuestion
 *
 * @property int $id
 * @property int $form_template_id
 * @property string $key
 * @property string $label
 * @property string $type
 * @property array|null $options
 * @property bool $is_required
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property FormTemplate $form_template
 * @property Collection|AppointmentFormAnswer[] $appointment_form_answers
 *
 * @package App\Models
 */
class FormQuestion extends Model
{
	protected $table = 'form_questions';

	protected $casts = [
		'form_template_id' => 'int',
		'options' => 'json',
		'is_required' => 'bool',
		'sort_order' => 'int'
	];

	protected $fillable = [
		'form_template_id',
		'key',
		'label',
		'type',
		'options',
		'is_required',
		'sort_order'
	];

	public function form_template(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(FormTemplate::class);
	}

	public function appointment_form_answers()
	{
		return $this->hasMany(AppointmentFormAnswer::class);
	}
}
