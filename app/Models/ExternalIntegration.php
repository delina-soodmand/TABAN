<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class ExternalIntegration
 * 
 * @property int $id
 * @property string $system_name
 * @property string $integration_type
 * @property string|null $base_url
 * @property bool $is_enabled
 * @property array|null $settings
 * @property string|null $secret_encrypted
 * @property Carbon|null $last_success_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * 
 * @property Collection|IntegrationLog[] $integration_logs
 *
 * @package App\Models
 */
class ExternalIntegration extends Model
{
	protected $table = 'external_integrations';

	protected $casts = [
		'is_enabled' => 'bool',
		'settings' => 'json',
		'last_success_at' => 'datetime'
	];

	protected $hidden = [
		'secret_encrypted'
	];

	protected $fillable = [
		'system_name',
		'integration_type',
		'base_url',
		'is_enabled',
		'settings',
		'secret_encrypted',
		'last_success_at'
	];

	public function integration_logs()
	{
		return $this->hasMany(IntegrationLog::class);
	}
}
