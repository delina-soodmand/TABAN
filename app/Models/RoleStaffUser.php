<?php

/**
 * Created by Reliese Model.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Class RoleStaffUser
 *
 * @property int $role_id
 * @property int $staff_user_id
 *
 * @property Role $role
 * @property StaffUser $staff_user
 *
 * @package App\Models
 */
class RoleStaffUser extends Model
{
	protected $table = 'role_staff_user';
	public $incrementing = false;
	public $timestamps = false;

	protected $casts = [
		'role_id' => 'int',
		'staff_user_id' => 'int'
	];

	public function role(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(Role::class);
	}

	public function staff_user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
		return $this->belongsTo(StaffUser::class);
	}
}
