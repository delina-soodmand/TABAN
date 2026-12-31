<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SMS / notification templates (notification_templates) and send logs
 * (notification_logs). Read-only overview with status filter on the logs.
 *
 * notification_logs.status enum: queued, sent, delivered, failed.
 */
class NotificationController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const STATUSES = ['queued', 'sent', 'delivered', 'failed'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, self::STATUSES, true)) {
            $status = '';
        }

        $templates = NotificationTemplate::query()
            ->withCount('notification_logs')
            ->orderBy('key')
            ->get();

        $logsQuery = NotificationLog::query()
            ->with([
                'patient' => static fn ($q) => $q->withTrashed(),
                'appointment:id,booking_code',
            ]);

        if ($status !== '') {
            $logsQuery->where('status', $status);
        }

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $logsQuery->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('recipient', 'like', $like)
                    ->orWhere('message', 'like', $like)
                    ->orWhere('provider_message_id', 'like', $like);
            });
        }

        $logs = $logsQuery
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $statusCounts = [];

        foreach (self::STATUSES as $statusName) {
            $statusCounts[$statusName] = NotificationLog::query()->where('status', $statusName)->count();
        }

        return view('admin.pages.notifications.index', array_merge([
            'templates' => $templates,
            'logs' => $logs,
            'search' => $search,
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
            'channelLabels' => $this->channelLabels(),
            'statusCounts' => $statusCounts,
        ], $this->adminLayoutData()));
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            'queued' => 'در صف ارسال',
            'sent' => 'ارسال شده',
            'delivered' => 'تحویل شده',
            'failed' => 'ناموفق',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function channelLabels(): array
    {
        return [
            'sms' => 'پیامک',
            'email' => 'ایمیل',
            'database' => 'پیام درون‌برنامه‌ای',
        ];
    }
}
