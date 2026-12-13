<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class DeviceWarranty
 *
 * @property int $id
 * @property int $device_id
 * @property string|null $provider
 * @property string|null $contract_number
 * @property Carbon|null $starts_on
 * @property Carbon|null $ends_on
 * @property string|null $terms
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property Device $device
 *
 * @package App\Models
 */
class DeviceWarranty extends Model
{
	protected $table = 'device_warranties';

	protected $casts = [
		'device_id' => 'int',
		'starts_on' => 'datetime',
		'ends_on' => 'datetime'
	];

	protected $fillable = [
		'device_id',
		'provider',
		'contract_number',
		'starts_on',
		'ends_on',
		'terms'
	];

	public function device(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Device::class);
	}
}
