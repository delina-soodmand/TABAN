<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use App\Enums\IntegrationStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class IntegrationLog
 *
 * @property int $id
 * @property int|null $external_integration_id
 * @property string $direction
 * @property string $event
 * @property string|null $external_reference
 * @property IntegrationStatus $status
 * @property array|null $request_payload
 * @property array|null $response_payload
 * @property string|null $error_message
 * @property Carbon|null $processed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property ExternalIntegration|null $external_integration
 *
 * @package App\Models
 */
class IntegrationLog extends Model
{
	protected $table = 'integration_logs';

	protected $casts = [
		'status' => IntegrationStatus::class,
		'external_integration_id' => 'int',
		'request_payload' => 'json',
		'response_payload' => 'json',
		'processed_at' => 'datetime'
	];

	protected $fillable = [
		'external_integration_id',
		'direction',
		'event',
		'external_reference',
		'status',
		'request_payload',
		'response_payload',
		'error_message',
		'processed_at'
	];

	public function external_integration(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(ExternalIntegration::class);
	}
}
