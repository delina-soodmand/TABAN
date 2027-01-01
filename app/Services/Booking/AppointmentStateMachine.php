<?php

namespace App\Services\Booking;

use App\Enums\AppointmentStatus;
use DomainException;

/**
 * Explicit appointment state machine for the TABAN clinic workflow.
 *
 * Allowed transitions:
 *   pending       -> confirmed | awaiting_call | cancelled
 *   awaiting_call -> confirmed | cancelled
 *   confirmed     -> checked_in | in_progress | cancelled | no_show
 *   checked_in    -> in_progress | cancelled | no_show
 *   in_progress   -> completed | cancelled
 *   completed     -> terminal
 *   cancelled     -> terminal
 *   no_show       -> terminal
 *
 * Every status write in the booking / payment / cancellation flows should go
 * through this map so an appointment can never jump into an impossible state
 * (e.g. cancelled -> confirmed, completed -> pending, ...).
 */
class AppointmentStateMachine
{
    /** @var array<string, array<int, string>> */
    private const TRANSITIONS = [
        AppointmentStatus::PENDING->value => [
            AppointmentStatus::CONFIRMED->value,
            AppointmentStatus::AWAITING_CALL->value,
            AppointmentStatus::CANCELLED->value,
        ],
        AppointmentStatus::AWAITING_CALL->value => [
            AppointmentStatus::CONFIRMED->value,
            AppointmentStatus::CANCELLED->value,
        ],
        AppointmentStatus::CONFIRMED->value => [
            AppointmentStatus::CHECKED_IN->value,
            AppointmentStatus::IN_PROGRESS->value,
            AppointmentStatus::CANCELLED->value,
            AppointmentStatus::NO_SHOW->value,
        ],
        AppointmentStatus::CHECKED_IN->value => [
            AppointmentStatus::IN_PROGRESS->value,
            AppointmentStatus::CANCELLED->value,
            AppointmentStatus::NO_SHOW->value,
        ],
        AppointmentStatus::IN_PROGRESS->value => [
            AppointmentStatus::COMPLETED->value,
            AppointmentStatus::CANCELLED->value,
        ],
        AppointmentStatus::COMPLETED->value => [],
        AppointmentStatus::CANCELLED->value => [],
        AppointmentStatus::NO_SHOW->value => [],
    ];

    /** @var array<string, string> */
    private const LABELS = [
        AppointmentStatus::PENDING->value => 'در انتظار ثبت',
        AppointmentStatus::AWAITING_CALL->value => 'در انتظار تماس پذیرش',
        AppointmentStatus::CONFIRMED->value => 'تأیید شده',
        AppointmentStatus::CHECKED_IN->value => 'پذیرش شده',
        AppointmentStatus::IN_PROGRESS->value => 'در حال تصویربرداری',
        AppointmentStatus::COMPLETED->value => 'تکمیل شده',
        AppointmentStatus::CANCELLED->value => 'لغو شده',
        AppointmentStatus::NO_SHOW->value => 'عدم مراجعه',
    ];

    /**
     * Normalise an AppointmentStatus enum or its string value to the DB value.
     */
    public static function value(AppointmentStatus|string $status): string
    {
        return $status instanceof AppointmentStatus ? $status->value : (string) $status;
    }

    /**
     * True only when $from -> $to is a defined, allowed transition.
     */
    public static function canTransition(AppointmentStatus|string $from, AppointmentStatus|string $to): bool
    {
        $fromValue = self::value($from);
        $toValue = self::value($to);

        if (! array_key_exists($fromValue, self::TRANSITIONS)) {
            return false;
        }

        return in_array($toValue, self::TRANSITIONS[$fromValue], true);
    }

    /**
     * All statuses the appointment may legitimately move to from $from.
     *
     * @return array<int, string>
     */
    public static function allowedNext(AppointmentStatus|string $from): array
    {
        $fromValue = self::value($from);

        return self::TRANSITIONS[$fromValue] ?? [];
    }

    /**
     * Terminal states can never leave their status.
     */
    public static function isTerminal(AppointmentStatus|string $status): bool
    {
        $value = self::value($status);

        return array_key_exists($value, self::TRANSITIONS) && self::TRANSITIONS[$value] === [];
    }

    /**
     * Persian label for a status (used in user-facing error messages).
     */
    public static function label(AppointmentStatus|string $status): string
    {
        $value = self::value($status);

        return self::LABELS[$value] ?? $value;
    }

    /**
     * Clean Persian error message for a forbidden transition.
     */
    public static function transitionErrorMessage(AppointmentStatus|string $from, AppointmentStatus|string $to): string
    {
        return 'تغییر وضعیت نوبت از «' . self::label($from) . '» به «' . self::label($to) . '» مجاز نیست.';
    }

    /**
     * Throws a DomainException with a clean Persian message when the transition
     * is not allowed.
     *
     * @throws DomainException
     */
    public static function assertTransition(AppointmentStatus|string $from, AppointmentStatus|string $to): void
    {
        if (! self::canTransition($from, $to)) {
            throw new DomainException(self::transitionErrorMessage($from, $to));
        }
    }
}
