<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ServiceCategory
 * 
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * 
 * @property Collection|Service[] $services
 *
 * @package App\Models
 */
class ServiceCategory extends Model
{
	protected $table = 'service_categories';

	protected $casts = [
		'is_active' => 'bool'
	];

	protected $fillable = [
		'name',
		'slug',
		'description',
		'is_active'
	];

	public function services()
	{
		return $this->hasMany(Service::class);
	}
}
