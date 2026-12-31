<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class FormTemplate
 *
 * @property int $id
 * @property int $service_id
 * @property int|null $service_category_id
 * @property string $title
 * @property int $version
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Service $service
 * @property ServiceCategory|null $service_category
 * @property Collection|FormQuestion[] $form_questions
 *
 * @package App\Models
 */
class FormTemplate extends Model
{
	protected $table = 'form_templates';

	protected $casts = [
		'service_id' => 'int',
		'service_category_id' => 'int',
		'version' => 'int',
		'is_active' => 'bool'
	];

	protected $fillable = [
		'service_id',
		'service_category_id',
		'title',
		'version',
		'is_active'
	];

	public function service(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Service::class);
	}

	public function service_category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(ServiceCategory::class, 'service_category_id');
	}

	public function form_questions()
	{
		return $this->hasMany(FormQuestion::class);
	}
}
