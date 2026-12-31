<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AuditLog;
use App\Models\ClinicBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Shared helpers for the TABAN admin panel controllers.
 *
 * - adminLayoutData(): variables that admin.layouts.master (sidebar + topbar)
 *   read on every page: $activeBranch and $awaitingCallCount.
 * - writeAuditLog(): one audit_logs row for staff actions.
 */
trait InteractsWithAdminPanel
{
    /**
     * @return array{activeBranch: ClinicBranch|null, awaitingCallCount: int}
     */
    protected function adminLayoutData(): array
    {
        $activeBranch = ClinicBranch::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        $awaitingCallCount = Appointment::query()
            ->where('status', AppointmentStatus::AWAITING_CALL->value)
            ->count();

        return [
            'activeBranch' => $activeBranch,
            'awaitingCallCount' => $awaitingCallCount,
        ];
    }

    /**
     * Write one row to audit_logs.
     * audit_logs.created_at is filled by the database default (useCurrent),
     * and the AuditLog model has $timestamps = false.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    protected function writeAuditLog(
        Request $request,
        string $action,
        ?Model $auditable = null,
        ?int $patientId = null,
        array $oldValues = [],
        array $newValues = [],
    ): void {
        $staffId = auth('staff')->id();

        AuditLog::query()->create([
            'staff_user_id' => $staffId ? (int) $staffId : null,
            'patient_id' => $patientId,
            'action' => $action,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'old_values' => $oldValues === [] ? null : $oldValues,
            'new_values' => $newValues === [] ? null : $newValues,
        ]);
    }
}
