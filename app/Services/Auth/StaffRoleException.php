<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * Domain error for a refused staff/role/active mutation (Persian message is safe
 * to flash straight back to the admin panel).
 */
class StaffRoleException extends RuntimeException
{
}
