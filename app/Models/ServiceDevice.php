<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Class ServiceDevice
 *
 * @property int $service_id
 * @property int $device_id
 * @property int|null $capacity_override
 * @property bool $is_default
 *
 * @property Device $device
 * @property Service $service
 *
 * @package App\Models
 */
class ServiceDevice extends Model
{
	protected $table = 'service_device';
	public $incrementing = false;
	public $timestamps = false;

	protected $casts = [
		'service_id' => 'int',
		'device_id' => 'int',
		'capacity_override' => 'int',
		'is_default' => 'bool'
	];

	protected $fillable = [
		'capacity_override',
		'is_default'
	];

	public function device(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Device::class);
	}

	public function service(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Service::class);
	}
}
