<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ClinicSetting
 * 
 * @property int $id
 * @property string $key
 * @property string|null $value
 * @property string $type
 * @property bool $is_public
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @package App\Models
 */
class ClinicSetting extends Model
{
	protected $table = 'clinic_settings';

	protected $casts = [
		'is_public' => 'bool'
	];

	protected $fillable = [
		'key',
		'value',
		'type',
		'is_public'
	];
}
