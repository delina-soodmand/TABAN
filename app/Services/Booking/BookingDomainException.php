<?php

namespace App\Services\Booking;

use RuntimeException;

/**
 * Clean domain error thrown by BookingLockHelper when a locked booking
 * resource no longer exists or is inactive (D-05 / D-06 / D-07).
 *
 * Controllers translate this into a Persian validation error / 422 response
 * instead of letting a null-dereference become a 500.
 */
class BookingDomainException extends RuntimeException
{
    public function __construct(string $message, private readonly string $field = 'selected_slot')
    {
        parent::__construct($message);
    }

    public function field(): string
    {
        return $this->field;
    }
}
