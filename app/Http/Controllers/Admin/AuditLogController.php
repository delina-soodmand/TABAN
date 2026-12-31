<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffUser;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

/**
 * Audit logs (audit_logs) with filters by action, actor (staff user) and date.
 *
 * audit_logs has created_at only (no updated_at) and AuditLog::$timestamps = false.
 */
class AuditLogController extends Controller
{
    use InteractsWithAdminPanel;

    public function index(Request $request): View
    {
        $action = trim((string) $request->query('action', ''));
        $staffUserId = $this->positiveIntOrNull($request->query('staff_user_id'));
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $query = AuditLog::query()->with([
            'staff_user' => static fn ($q) => $q->withTrashed(),
            'patient' => static fn ($q) => $q->withTrashed(),
        ]);

        if ($action !== '') {
            $query->where('action', 'like', '%' . PersianDigits::toLatin($action) . '%');
        }

        if ($staffUserId !== null) {
            $query->where('staff_user_id', $staffUserId);
        }

        if ($dateFrom !== null) {
            $query->whereDate('created_at', '>=', $dateFrom->toDateString());
        }

        if ($dateTo !== null) {
            $query->whereDate('created_at', '<=', $dateTo->toDateString());
        }

        $logs = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $staffOptions = StaffUser::withTrashed()
            ->orderBy('name')
            ->get(['id', 'name']);

        $actionOptions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->limit(200)
            ->pluck('action')
            ->all();

        return view('admin.pages.audit-logs.index', array_merge([
            'logs' => $logs,
            'staffOptions' => $staffOptions,
            'actionOptions' => $actionOptions,
            'action' => $action,
            'staffUserId' => $staffUserId,
            'dateFrom' => $request->query('date_from'),
            'dateTo' => $request->query('date_to'),
        ], $this->adminLayoutData()));
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim(PersianDigits::toLatin($value));

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }
}
