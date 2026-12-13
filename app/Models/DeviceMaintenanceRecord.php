<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\DeviceMaintenanceStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class DeviceMaintenanceRecord
 *
 * @property int $id
 * @property int $device_id
 * @property int|null $created_by_staff_user_id
 * @property string $type
 * @property string $title
 * @property string|null $description
 * @property Carbon $starts_at
 * @property Carbon|null $ends_at
 * @property float|null $cost
 * @property string|null $vendor
 * @property DeviceMaintenanceStatus $status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property StaffUser|null $staff_user
 * @property Device $device
 *
 * @package App\Models
 */
class DeviceMaintenanceRecord extends Model
{
	protected $table = 'device_maintenance_records';

	protected $casts = [
		'status' => DeviceMaintenanceStatus::class,
		'device_id' => 'int',
		'created_by_staff_user_id' => 'int',
		'starts_at' => 'datetime',
		'ends_at' => 'datetime',
		'cost' => 'float'
	];

	protected $fillable = [
		'device_id',
		'created_by_staff_user_id',
		'type',
		'title',
		'description',
		'starts_at',
		'ends_at',
		'cost',
		'vendor',
		'status'
	];

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class, 'created_by_staff_user_id');
	}

	public function device(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Device::class);
	}
}
