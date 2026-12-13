<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class NotificationTemplate
 * 
 * @property int $id
 * @property string $key
 * @property string $channel
 * @property string|null $subject
 * @property string $body
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * 
 * @property Collection|NotificationLog[] $notification_logs
 *
 * @package App\Models
 */
class NotificationTemplate extends Model
{
	protected $table = 'notification_templates';

	protected $casts = [
		'is_active' => 'bool'
	];

	protected $fillable = [
		'key',
		'channel',
		'subject',
		'body',
		'is_active'
	];

	public function notification_logs()
	{
		return $this->hasMany(NotificationLog::class);
	}
}
