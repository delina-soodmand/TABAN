<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class OtpCode
 * 
 * @property int $id
 * @property string $phone
 * @property string $purpose
 * @property string $code_hash
 * @property int $attempts
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @package App\Models
 */
class OtpCode extends Model
{
	protected $table = 'otp_codes';

	protected $casts = [
		'attempts' => 'int',
		'expires_at' => 'datetime',
		'consumed_at' => 'datetime'
	];

	protected $fillable = [
		'phone',
		'purpose',
		'code_hash',
		'attempts',
		'expires_at',
		'consumed_at'
	];
}
