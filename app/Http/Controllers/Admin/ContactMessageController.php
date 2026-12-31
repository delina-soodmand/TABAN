<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Contact form submissions from the public site (contact_messages).
 * status enum: new, read, replied, archived.
 */
class ContactMessageController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const STATUSES = ['new', 'read', 'replied', 'archived'];

    /** Statuses that a staff member can set from the panel. */
    private const ACTIONABLE_STATUSES = ['read', 'replied', 'archived'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, self::STATUSES, true)) {
            $status = '';
        }

        $query = ContactMessage::query()
            ->with([
                'clinic_branch',
                'handled_by_staff_user' => static fn ($q) => $q->withTrashed(),
            ]);

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhere('message', 'like', $like);
            });
        }

        $messages = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $counts = [];

        foreach (self::STATUSES as $statusName) {
            $counts[$statusName] = ContactMessage::query()->where('status', $statusName)->count();
        }

        return view('admin.pages.contact-messages.index', array_merge([
            'messages' => $messages,
            'search' => $search,
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
            'counts' => $counts,
        ], $this->adminLayoutData()));
    }

    /**
     * PATCH /admin/contact-messages/{contactMessage}/status
     * Marks a message as read / replied / archived and stores an optional staff note.
     */
    public function updateStatus(Request $request, ContactMessage $contactMessage): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(self::ACTIONABLE_STATUSES)],
            'staff_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'status.required' => 'وضعیت پیام را انتخاب کنید.',
            'status.in' => 'وضعیت انتخاب‌شده معتبر نیست.',
            'staff_note.max' => 'یادداشت پرسنل حداکثر ۲۰۰۰ کاراکتر است.',
        ]);

        $oldStatus = (string) $contactMessage->status;
        $newStatus = (string) $validated['status'];
        $staffId = auth('staff')->id();

        $contactMessage->status = $newStatus;
        $contactMessage->handled_by_staff_user_id = $staffId;

        if (array_key_exists('staff_note', $validated) && $validated['staff_note'] !== null) {
            $note = trim((string) $validated['staff_note']);
            $contactMessage->staff_note = $note === '' ? $contactMessage->staff_note : $note;
        }

        if ($newStatus === 'replied' && $contactMessage->replied_at === null) {
            $contactMessage->replied_at = now();
        }

        $contactMessage->save();

        $this->writeAuditLog(
            $request,
            'contact_message.status_updated',
            $contactMessage,
            null,
            ['status' => $oldStatus],
            [
                'contact_message_id' => (int) $contactMessage->id,
                'status' => $newStatus,
                'handled_by_staff_user_id' => $staffId,
                'replied_at' => $contactMessage->replied_at?->toDateTimeString(),
            ],
        );

        $label = $this->statusLabels()[$newStatus] ?? $newStatus;

        return back()->with('success', 'وضعیت پیام به «' . $label . '» تغییر کرد.');
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            'new' => 'جدید',
            'read' => 'خوانده شده',
            'replied' => 'پاسخ داده شده',
            'archived' => 'بایگانی شده',
        ];
    }
}
