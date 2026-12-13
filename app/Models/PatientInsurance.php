<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Class PatientInsurance
 *
 * @property int $id
 * @property int $patient_id
 * @property int $insurance_company_id
 * @property string|null $policy_number
 * @property string|null $insured_person_name
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_until
 * @property string|null $document_path
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 *
 * @property InsuranceCompany $insurance_company
 * @property Patient $patient
 *
 * @package App\Models
 */
class PatientInsurance extends Model
{
	protected $table = 'patient_insurances';

	protected $casts = [
		'patient_id' => 'int',
		'insurance_company_id' => 'int',
		'valid_from' => 'datetime',
		'valid_until' => 'datetime',
		'is_primary' => 'bool'
	];

	protected $fillable = [
		'patient_id',
		'insurance_company_id',
		'policy_number',
		'insured_person_name',
		'valid_from',
		'valid_until',
		'document_path',
		'is_primary'
	];

	public function insurance_company(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(InsuranceCompany::class);
	}

	public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Patient::class);
	}
}
