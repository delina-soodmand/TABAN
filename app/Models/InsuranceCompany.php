<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Class InsuranceCompany
 * 
 * @property int $id
 * @property string $name
 * @property string|null $code
 * @property string|null $phone
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * 
 * @property Collection|PatientInsurance[] $patient_insurances
 *
 * @package App\Models
 */
class InsuranceCompany extends Model
{
	protected $table = 'insurance_companies';

	protected $casts = [
		'is_active' => 'bool'
	];

	protected $fillable = [
		'name',
		'code',
		'phone',
		'is_active'
	];

	public function patient_insurances()
	{
		return $this->hasMany(PatientInsurance::class);
	}
}
