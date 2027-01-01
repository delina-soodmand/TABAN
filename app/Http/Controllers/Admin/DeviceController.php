<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeviceMaintenanceStatus;
use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\ClinicBranch;
use App\Models\Device;
use App\Models\DeviceMaintenanceRecord;
use App\Support\JalaliDate;
use App\Support\PersianDigits;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Imaging devices (devices), their maintenance records and warranty alerts.
 *
 * devices.type enum: mri, ct, ultrasound, xray, mammography, other.
 * device_maintenance_records.type enum: preventive, repair, inspection, calibration.
 * device_maintenance_records.status enum (App\Enums\DeviceMaintenanceStatus):
 *   planned, in_progress, completed, cancelled.
 *
 * Schema notes (verified against the real migrations):
 *   - devices.code is unique, devices.serial_number is nullable + unique.
 *   - devices has softDeletes(): destroy() soft-deletes only when the device has
 *     no appointments / working_hours / device_maintenance_records.
 *   - device_maintenance_records.cost is stored in Rials; the forms accept Toman
 *     and convert (* 10) before saving.
 *   - starts_at / ends_at accept BOTH Jalali (1405/10/11) and Gregorian
 *     (2027-01-01) dates through App\Support\JalaliDate::parseInput(), plus an
 *     optional HH:MM time input (starts_at_time / ends_at_time).
 *
 * The index() eager-load closures are intentionally untyped (static fn ($q) => ...)
 * — the Laravel 13 eager-load fix from taban-admin-eager-load-fix is preserved.
 */
class DeviceController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const TYPES = ['mri', 'ct', 'ultrasound', 'xray', 'mammography', 'other'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $type = trim((string) $request->query('type', ''));

        if (! in_array($type, self::TYPES, true)) {
            $type = '';
        }

        $query = Device::query()
            ->with('clinic_branch')
            ->withCount(['appointments', 'device_maintenance_records']);

        if ($type !== '') {
            $query->where('type', $type);
        }

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('serial_number', 'like', $like)
                    ->orWhere('manufacturer', 'like', $like)
                    ->orWhere('model', 'like', $like);
            });
        }

        $devices = $query
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $maintenanceRecords = DeviceMaintenanceRecord::query()
            ->with([
                'device' => static fn ($q) => $q->withTrashed(),
                'staff_user',
            ])
            ->orderByDesc('starts_at')
            ->limit(15)
            ->get();

        $today = now()->toDateString();

        $activeMaintenanceCount = DeviceMaintenanceRecord::query()
            ->whereIn('status', ['planned', 'in_progress'])
            ->count();

        $devicesCount = Device::query()->count();

        $activeDevicesCount = Device::query()->where('is_active', true)->count();

        $branches = ClinicBranch::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        return view('admin.pages.devices.index', array_merge([
            'devices' => $devices,
            'maintenanceRecords' => $maintenanceRecords,
            'search' => $search,
            'type' => $type,
            'typeLabels' => $this->typeLabels(),
            'maintenanceTypeLabels' => $this->maintenanceTypeLabels(),
            'maintenanceStatusLabels' => $this->maintenanceStatusLabels(),
            'activeMaintenanceCount' => $activeMaintenanceCount,
            'devicesCount' => $devicesCount,
            'activeDevicesCount' => $activeDevicesCount,
            'branches' => $branches,
            'today' => $today,
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/devices
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedDevice($request);

        $device = Device::query()->create($data);

        $this->writeAuditLog(
            $request,
            'device.created',
            $device,
            null,
            [],
            $this->deviceSnapshot($device),
        );

        return redirect()
            ->route('admin.devices.index')
            ->with('success', 'دستگاه «' . $device->name . '» ثبت شد.');
    }

    /**
     * PATCH /admin/devices/{device}
     */
    public function update(Request $request, Device $device): RedirectResponse
    {
        $data = $this->validatedDevice($request, $device);

        $old = $this->deviceSnapshot($device);

        $device->fill($data);
        $device->save();

        $this->writeAuditLog(
            $request,
            'device.updated',
            $device,
            null,
            $old,
            $this->deviceSnapshot($device),
        );

        return back()->with('success', 'دستگاه «' . $device->name . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/devices/{device}
     *
     * Devices are soft-deleted (devices.deleted_at). Deleting is refused when the
     * device is still referenced by appointments, working_hours or maintenance
     * records — staff are told to disable it instead.
     */
    public function destroy(Request $request, Device $device): RedirectResponse
    {
        $appointmentsCount = $device->appointments()->count();
        $workingHoursCount = $device->working_hours()->count();
        $maintenanceCount = $device->device_maintenance_records()->count();

        if ($appointmentsCount > 0 || $workingHoursCount > 0 || $maintenanceCount > 0) {
            $parts = [];

            if ($appointmentsCount > 0) {
                $parts[] = $appointmentsCount . ' نوبت';
            }

            if ($workingHoursCount > 0) {
                $parts[] = $workingHoursCount . ' بازهٔ ساعات کاری';
            }

            if ($maintenanceCount > 0) {
                $parts[] = $maintenanceCount . ' سابقهٔ نگهداری/تعمیر';
            }

            return back()->with('error',
                'دستگاه «' . $device->name . '» به ' . implode('، ', $parts) . ' متصل است و قابل حذف نیست. '
                . 'به‌جای حذف، آن را غیرفعال کنید تا در نوبت‌دهی جدید استفاده نشود.'
            );
        }

        $snapshot = $this->deviceSnapshot($device);

        $device->delete();

        $this->writeAuditLog(
            $request,
            'device.deleted',
            $device,
            null,
            $snapshot,
            [],
        );

        return back()->with('success', 'دستگاه «' . $device->name . '» حذف شد.');
    }

    /**
     * PATCH /admin/devices/{device}/toggle
     */
    public function toggle(Request $request, Device $device): RedirectResponse
    {
        $old = (bool) $device->is_active;
        $device->is_active = ! $old;
        $device->save();

        $this->writeAuditLog(
            $request,
            'device.toggled',
            $device,
            null,
            ['is_active' => $old],
            ['device_id' => (int) $device->id, 'is_active' => (bool) $device->is_active],
        );

        return back()->with('success', $device->is_active
            ? 'دستگاه «' . $device->name . '» فعال شد.'
            : 'دستگاه «' . $device->name . '» غیرفعال شد.');
    }

    /**
     * POST /admin/devices/{device}/maintenance
     * Gated by staff.permission:devices.maintenance|devices.manage.
     */
    public function storeMaintenance(Request $request, Device $device): RedirectResponse
    {
        $data = $this->validatedMaintenance($request);

        $staffId = auth('staff')->id();

        $record = DeviceMaintenanceRecord::query()->create([
            'device_id' => (int) $device->id,
            'created_by_staff_user_id' => $staffId ? (int) $staffId : null,
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'],
            'starts_at' => $data['starts_at'],
            'ends_at' => $data['ends_at'],
            'cost' => $data['cost'],
            'vendor' => $data['vendor'],
            'status' => $data['status'],
        ]);

        $this->writeAuditLog(
            $request,
            'device_maintenance.created',
            $record,
            null,
            [],
            $this->maintenanceSnapshot($record),
        );

        return back()->with('success',
            'سابقهٔ نگهداری «' . $record->title . '» برای دستگاه «' . $device->name . '» ثبت شد.'
        );
    }

    /**
     * PATCH /admin/devices/maintenance/{maintenanceRecord}/status
     * Gated by staff.permission:devices.maintenance|devices.manage.
     *
     * Only "status" is mandatory. When the request also carries title / type /
     * vendor / description / cost_toman / starts_at / ends_at (the full edit form
     * on devices.index) those fields are validated and updated too; a status-only
     * request leaves every other column untouched.
     */
    public function updateMaintenanceStatus(Request $request, DeviceMaintenanceRecord $maintenanceRecord): RedirectResponse
    {
        $data = [
            'status' => trim(PersianDigits::toLatin((string) $request->input('status', ''))),
        ];

        $rules = [
            'status' => ['required', Rule::in($this->maintenanceStatusValues())],
        ];

        if ($request->has('title')) {
            $data['title'] = trim((string) $request->input('title', ''));
            $rules['title'] = ['required', 'string', 'max:255'];
        }

        if ($request->has('type')) {
            $data['type'] = trim(PersianDigits::toLatin((string) $request->input('type', '')));
            $rules['type'] = ['required', Rule::in(array_keys($this->maintenanceTypeLabels()))];
        }

        if ($request->has('vendor')) {
            $data['vendor'] = trim((string) $request->input('vendor', '')) ?: null;
            $rules['vendor'] = ['nullable', 'string', 'max:255'];
        }

        if ($request->has('description')) {
            $data['description'] = trim((string) $request->input('description', '')) ?: null;
            $rules['description'] = ['nullable', 'string', 'max:5000'];
        }

        if ($request->has('cost_toman')) {
            $data['cost_toman'] = $this->normalizeAmountInput($request->input('cost_toman'));
            $rules['cost_toman'] = ['nullable', 'numeric', 'min:0', 'max:100000000000'];
        }

        $datetimeFields = [];

        foreach (['starts_at', 'ends_at'] as $field) {
            if ($request->has($field) || $request->has($field . '_jalali') || $request->has($field . '_time')) {
                $datetimeFields[$field] = $this->resolveDateTimeInput(
                    $request,
                    $field,
                    $field === 'starts_at' ? 'شروع' : 'پایان'
                );
            }
        }

        $validated = Validator::make($data, $rules, $this->maintenanceMessages())->validate();

        $newStartsAt = array_key_exists('starts_at', $datetimeFields)
            ? $datetimeFields['starts_at']
            : $maintenanceRecord->starts_at;

        $newEndsAt = array_key_exists('ends_at', $datetimeFields)
            ? $datetimeFields['ends_at']
            : $maintenanceRecord->ends_at;

        if (array_key_exists('starts_at', $datetimeFields) && $newStartsAt === null) {
            throw ValidationException::withMessages([
                'starts_at' => ['زمان شروع نگهداری الزامی است — تاریخ شمسی را انتخاب یا وارد کنید (مثلاً ۱۴۰۵/۱۰/۱۱).'],
            ]);
        }

        if ($newStartsAt !== null && $newEndsAt !== null && $newEndsAt->lessThanOrEqualTo($newStartsAt)) {
            throw ValidationException::withMessages([
                'ends_at' => ['زمان پایان باید بعد از زمان شروع باشد.'],
            ]);
        }

        $old = $this->maintenanceSnapshot($maintenanceRecord);

        $maintenanceRecord->status = $validated['status'];

        if (array_key_exists('title', $validated)) {
            $maintenanceRecord->title = (string) $validated['title'];
        }

        if (array_key_exists('type', $validated)) {
            $maintenanceRecord->type = (string) $validated['type'];
        }

        if (array_key_exists('vendor', $validated)) {
            $maintenanceRecord->vendor = $validated['vendor'];
        }

        if (array_key_exists('description', $validated)) {
            $maintenanceRecord->description = $validated['description'];
        }

        if (array_key_exists('cost_toman', $validated)) {
            $maintenanceRecord->cost = $validated['cost_toman'] !== null
                ? round(((float) $validated['cost_toman']) * 10, 2)
                : null;
        }

        if (array_key_exists('starts_at', $datetimeFields)) {
            $maintenanceRecord->starts_at = $newStartsAt;
        }

        if (array_key_exists('ends_at', $datetimeFields)) {
            $maintenanceRecord->ends_at = $newEndsAt;
        }

        $maintenanceRecord->save();

        $this->writeAuditLog(
            $request,
            'device_maintenance.updated',
            $maintenanceRecord,
            null,
            $old,
            $this->maintenanceSnapshot($maintenanceRecord),
        );

        return back()->with('success', 'سابقهٔ نگهداری «' . $maintenanceRecord->title . '» به‌روزرسانی شد.');
    }

    // ---------------------------------------------------------------------
    // Validation / normalisation helpers
    // ---------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function validatedDevice(Request $request, ?Device $device = null): array
    {
        $commissionedAt = $this->resolveDateInput($request, 'commissioned_at', 'تاریخ بهره‌برداری');

        $capacityRaw = trim(PersianDigits::toLatin((string) $request->input('capacity_per_slot', '1')));
        if ($capacityRaw === '') {
            $capacityRaw = '1';
        }

        $serialNumber = trim(PersianDigits::toLatin((string) $request->input('serial_number', '')));

        $data = [
            'clinic_branch_id' => $this->positiveIntOrNull($request->input('clinic_branch_id')),
            'code' => trim(PersianDigits::toLatin((string) $request->input('code', ''))),
            'name' => trim((string) $request->input('name', '')),
            'type' => trim(PersianDigits::toLatin((string) $request->input('type', 'other'))),
            'manufacturer' => trim((string) $request->input('manufacturer', '')) ?: null,
            'model' => trim((string) $request->input('model', '')) ?: null,
            'serial_number' => $serialNumber !== '' ? $serialNumber : null,
            'capacity_per_slot' => $capacityRaw,
            'commissioned_at' => $commissionedAt instanceof Carbon ? $commissionedAt->toDateString() : null,
            'is_active' => $request->input('is_active', '1'),
            'notes' => trim((string) $request->input('notes', '')) ?: null,
        ];

        $codeUnique = Rule::unique('devices', 'code');
        $serialUnique = Rule::unique('devices', 'serial_number');

        if ($device !== null) {
            $codeUnique->ignore($device->id);
            $serialUnique->ignore($device->id);
        }

        return Validator::make($data, [
            'clinic_branch_id' => ['nullable', 'integer', 'exists:clinic_branches,id'],
            'code' => ['required', 'string', 'max:100', $codeUnique],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(self::TYPES)],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:100', $serialUnique],
            'capacity_per_slot' => ['required', 'integer', 'min:1', 'max:65535'],
            'commissioned_at' => ['nullable', 'date_format:Y-m-d'],
            'is_active' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], $this->deviceMessages())->validate();
    }

    /**
     * Validates the maintenance "add" form and returns normalised values
     * (cost converted from Toman to Rials, dates as Carbon instances).
     *
     * @return array{type: string, title: string, description: string|null, starts_at: Carbon, ends_at: Carbon|null, cost: float|null, vendor: string|null, status: string}
     */
    private function validatedMaintenance(Request $request): array
    {
        $startsAt = $this->resolveDateTimeInput($request, 'starts_at', 'شروع');
        $endsAt = $this->resolveDateTimeInput($request, 'ends_at', 'پایان');

        $data = [
            'type' => trim(PersianDigits::toLatin((string) $request->input('type', 'preventive'))),
            'title' => trim((string) $request->input('title', '')),
            'description' => trim((string) $request->input('description', '')) ?: null,
            'starts_at' => $startsAt instanceof Carbon ? $startsAt->toDateTimeString() : null,
            'ends_at' => $endsAt instanceof Carbon ? $endsAt->toDateTimeString() : null,
            'cost_toman' => $this->normalizeAmountInput($request->input('cost_toman')),
            'vendor' => trim((string) $request->input('vendor', '')) ?: null,
            'status' => trim(PersianDigits::toLatin((string) $request->input('status', DeviceMaintenanceStatus::PLANNED->value))),
        ];

        $validated = Validator::make($data, [
            'type' => ['required', 'string', Rule::in(array_keys($this->maintenanceTypeLabels()))],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'date_format:Y-m-d H:i:s'],
            'ends_at' => ['nullable', 'date_format:Y-m-d H:i:s'],
            'cost_toman' => ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', Rule::in($this->maintenanceStatusValues())],
        ], $this->maintenanceMessages())->validate();

        $startsCarbon = Carbon::parse((string) $validated['starts_at']);
        $endsCarbon = isset($validated['ends_at']) && $validated['ends_at'] !== null
            ? Carbon::parse((string) $validated['ends_at'])
            : null;

        if ($endsCarbon !== null && $endsCarbon->lessThanOrEqualTo($startsCarbon)) {
            throw ValidationException::withMessages([
                'ends_at' => ['زمان پایان باید بعد از زمان شروع باشد.'],
            ]);
        }

        return [
            'type' => (string) $validated['type'],
            'title' => (string) $validated['title'],
            'description' => $validated['description'] ?? null,
            'starts_at' => $startsCarbon,
            'ends_at' => $endsCarbon,
            'cost' => isset($validated['cost_toman']) && $validated['cost_toman'] !== null
                ? round(((float) $validated['cost_toman']) * 10, 2)
                : null,
            'vendor' => $validated['vendor'] ?? null,
            'status' => (string) $validated['status'],
        ];
    }

    /**
     * Accepts the visible Jalali field (commissioned_at_jalali) or the hidden
     * Gregorian field (commissioned_at) and returns a Carbon date (00:00).
     * Both Jalali (۱۴۰۵/۱۰/۱۱) and Gregorian (2027-01-01) are accepted.
     */
    private function resolveDateInput(Request $request, string $field, string $label): ?Carbon
    {
        $jalaliRaw = $request->input($field . '_jalali');
        $hiddenRaw = $request->input($field);

        $jalaliInput = is_string($jalaliRaw) ? trim(PersianDigits::toLatin($jalaliRaw)) : '';
        $hiddenInput = is_string($hiddenRaw) ? trim(PersianDigits::toLatin($hiddenRaw)) : '';

        if ($jalaliInput !== '') {
            $parsed = JalaliDate::parseInput($jalaliInput);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        if ($hiddenInput !== '') {
            $parsed = JalaliDate::parseInput($hiddenInput);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        if ($jalaliInput !== '' || $hiddenInput !== '') {
            throw ValidationException::withMessages([
                $field => ['تاریخ ' . $label . ' معتبر نیست — تاریخ شمسی (مثلاً ۱۴۰۵/۱۰/۱۱) یا میلادی (2027-01-01) وارد کنید.'],
            ]);
        }

        return null;
    }

    /**
     * Accepts the visible Jalali field (<field>_jalali), the hidden Gregorian
     * field (<field>) or a datetime string ("2027-01-01 09:30"), plus an optional
     * <field>_time (HH:MM) time input. Returns a Carbon date-time in app timezone.
     */
    private function resolveDateTimeInput(Request $request, string $field, string $label): ?Carbon
    {
        $jalaliRaw = $request->input($field . '_jalali');
        $hiddenRaw = $request->input($field);

        $jalaliInput = is_string($jalaliRaw) ? trim(PersianDigits::toLatin($jalaliRaw)) : '';
        $hiddenInput = is_string($hiddenRaw) ? trim(PersianDigits::toLatin($hiddenRaw)) : '';

        $explicitTime = null;
        $timeRaw = $request->input($field . '_time');

        if (is_string($timeRaw) && trim(PersianDigits::toLatin($timeRaw)) !== '') {
            $explicitTime = $this->normalizeTimeInput($timeRaw);

            if ($explicitTime === null) {
                throw ValidationException::withMessages([
                    $field . '_time' => ['ساعت ' . $label . ' باید به قالب ۲۴ ساعته HH:MM باشد (مثلاً 09:30).'],
                ]);
            }
        }

        $date = null;
        $inlineTime = null;

        if ($jalaliInput !== '') {
            [$date, $inlineTime] = $this->parseDateTimeCandidate($jalaliInput);
        }

        if ($date === null && $hiddenInput !== '') {
            [$date, $inlineTime] = $this->parseDateTimeCandidate($hiddenInput);
        }

        if ($date === null) {
            if ($jalaliInput !== '' || $hiddenInput !== '') {
                throw ValidationException::withMessages([
                    $field => ['تاریخ ' . $label . ' معتبر نیست — تاریخ شمسی (مثلاً ۱۴۰۵/۱۰/۱۱) یا میلادی (2027-01-01) وارد کنید.'],
                ]);
            }

            return null;
        }

        $finalTime = $explicitTime !== null ? $explicitTime : $this->normalizeTimeInput($inlineTime);

        if ($finalTime !== null && preg_match('/^(\d{2}):(\d{2})$/', $finalTime, $matches) === 1) {
            $date = $date->copy()->setTime((int) $matches[1], (int) $matches[2]);
        }

        return $date;
    }

    /**
     * @return array{0: Carbon|null, 1: string|null} [date, inline time]
     */
    private function parseDateTimeCandidate(string $value): array
    {
        $time = null;

        if (preg_match('/^(.+?)[T\s]+(\d{1,2}:\d{2}(?::\d{2})?)$/', $value, $matches) === 1) {
            $value = trim($matches[1]);
            $time = $matches[2];
        }

        return [JalaliDate::parseInput($value), $time];
    }

    /**
     * Normalizes "8:30" / "08:30:00" / Persian digits into "HH:MM".
     * Returns null for empty or invalid input.
     */
    private function normalizeTimeInput(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim(PersianDigits::toLatin((string) $value));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{1,2})(?::\d{1,2})?$/', $value, $matches) === 1) {
            $hour = (int) $matches[1];
            $minute = (int) $matches[2];

            if ($hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59) {
                return sprintf('%02d:%02d', $hour, $minute);
            }
        }

        return null;
    }

    private function normalizeAmountInput(mixed $value): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = str_replace([',', '٬', ' '], '', trim(PersianDigits::toLatin((string) $value)));

        return $value === '' ? null : $value;
    }

    private function positiveIntOrNull(mixed $value): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    private function statusValue(DeviceMaintenanceRecord $record): string
    {
        $status = $record->status;

        if ($status instanceof DeviceMaintenanceStatus) {
            return $status->value;
        }

        return (string) $status;
    }

    /**
     * @return array<string, int|string|float|bool|null>
     */
    private function deviceSnapshot(Device $device): array
    {
        return [
            'device_id' => (int) $device->id,
            'clinic_branch_id' => $device->clinic_branch_id !== null ? (int) $device->clinic_branch_id : null,
            'code' => $device->code,
            'name' => $device->name,
            'type' => $device->type,
            'manufacturer' => $device->manufacturer,
            'model' => $device->model,
            'serial_number' => $device->serial_number,
            'capacity_per_slot' => (int) $device->capacity_per_slot,
            'commissioned_at' => $device->commissioned_at?->format('Y-m-d'),
            'is_active' => (bool) $device->is_active,
            'notes' => $device->notes,
        ];
    }

    /**
     * @return array<string, int|string|float|null>
     */
    private function maintenanceSnapshot(DeviceMaintenanceRecord $record): array
    {
        return [
            'device_maintenance_record_id' => (int) $record->id,
            'device_id' => (int) $record->device_id,
            'created_by_staff_user_id' => $record->created_by_staff_user_id !== null ? (int) $record->created_by_staff_user_id : null,
            'type' => $record->type,
            'title' => $record->title,
            'description' => $record->description,
            'starts_at' => $record->starts_at?->toDateTimeString(),
            'ends_at' => $record->ends_at?->toDateTimeString(),
            'cost' => $record->cost !== null ? (float) $record->cost : null,
            'vendor' => $record->vendor,
            'status' => $this->statusValue($record),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function maintenanceStatusValues(): array
    {
        return array_map(
            static fn (DeviceMaintenanceStatus $status): string => $status->value,
            DeviceMaintenanceStatus::cases()
        );
    }

    /**
     * @return array<string, string>
     */
    private function deviceMessages(): array
    {
        return [
            'clinic_branch_id.integer' => 'شعبهٔ انتخاب‌شده معتبر نیست.',
            'clinic_branch_id.exists' => 'شعبهٔ انتخاب‌شده در سامانه ثبت نشده است.',
            'code.required' => 'کد دستگاه را وارد کنید.',
            'code.max' => 'کد دستگاه حداکثر ۱۰۰ کاراکتر است.',
            'code.unique' => 'این کد دستگاه قبلاً برای دستگاه دیگری ثبت شده است (کد دستگاه باید یکتا باشد).',
            'name.required' => 'نام دستگاه را وارد کنید.',
            'name.max' => 'نام دستگاه حداکثر ۲۵۵ کاراکتر است.',
            'type.required' => 'نوع دستگاه را انتخاب کنید.',
            'type.in' => 'نوع دستگاه باید یکی از mri / ct / ultrasound / xray / mammography / other باشد.',
            'manufacturer.max' => 'نام سازنده حداکثر ۲۵۵ کاراکتر است.',
            'model.max' => 'مدل دستگاه حداکثر ۲۵۵ کاراکتر است.',
            'serial_number.max' => 'شماره سریال حداکثر ۱۰۰ کاراکتر است.',
            'serial_number.unique' => 'این شماره سریال قبلاً برای دستگاه دیگری ثبت شده است.',
            'capacity_per_slot.required' => 'ظرفیت هر نوبت را وارد کنید.',
            'capacity_per_slot.integer' => 'ظرفیت هر نوبت باید عدد صحیح باشد.',
            'capacity_per_slot.min' => 'ظرفیت هر نوبت حداقل ۱ است.',
            'capacity_per_slot.max' => 'ظرفیت هر نوبت حداکثر ۶۵۵۳۵ است.',
            'commissioned_at.date_format' => 'تاریخ بهره‌برداری معتبر نیست — تاریخ شمسی را دوباره وارد کنید (مثلاً ۱۴۰۵/۱۰/۱۱).',
            'is_active.required' => 'وضعیت فعال بودن دستگاه ارسال نشده است.',
            'is_active.boolean' => 'وضعیت فعال بودن دستگاه معتبر نیست.',
            'notes.max' => 'یادداشت حداکثر ۵۰۰۰ کاراکتر است.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function maintenanceMessages(): array
    {
        return [
            'type.required' => 'نوع سرویس/نگهداری را انتخاب کنید.',
            'type.in' => 'نوع سرویس باید یکی از preventive / repair / inspection / calibration باشد.',
            'title.required' => 'عنوان سابقهٔ نگهداری را وارد کنید.',
            'title.max' => 'عنوان حداکثر ۲۵۵ کاراکتر است.',
            'description.max' => 'توضیحات حداکثر ۵۰۰۰ کاراکتر است.',
            'starts_at.required' => 'زمان شروع نگهداری الزامی است — تاریخ شمسی را انتخاب یا وارد کنید (مثلاً ۱۴۰۵/۱۰/۱۱).',
            'starts_at.date_format' => 'زمان شروع معتبر نیست — تاریخ شمسی را دوباره وارد کنید (مثلاً ۱۴۰۵/۱۰/۱۱).',
            'ends_at.date_format' => 'زمان پایان معتبر نیست — تاریخ شمسی را دوباره وارد کنید.',
            'cost_toman.numeric' => 'هزینه باید عدد باشد (به تومان).',
            'cost_toman.min' => 'هزینه نمی‌تواند منفی باشد.',
            'cost_toman.max' => 'هزینهٔ واردشده بیش از حد مجاز است.',
            'vendor.max' => 'نام شرکت/فروشنده حداکثر ۲۵۵ کاراکتر است.',
            'status.required' => 'وضعیت نگهداری را انتخاب کنید.',
            'status.in' => 'وضعیت باید یکی از planned / in_progress / completed / cancelled باشد.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function typeLabels(): array
    {
        return [
            'mri' => 'ام‌آر‌آی (MRI)',
            'ct' => 'سی‌تی‌اسکن (CT)',
            'ultrasound' => 'سونوگرافی',
            'xray' => 'رادیوگرافی (X-Ray)',
            'mammography' => 'ماموگرافی',
            'other' => 'سایر',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function maintenanceTypeLabels(): array
    {
        return [
            'preventive' => 'سرویس دوره‌ای',
            'repair' => 'تعمیر',
            'inspection' => 'بازرسی',
            'calibration' => 'کالیبراسیون',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function maintenanceStatusLabels(): array
    {
        return [
            'planned' => 'برنامه‌ریزی‌شده',
            'in_progress' => 'در دست تعمیر',
            'completed' => 'اتمام سرویس',
            'cancelled' => 'لغو‌شده',
        ];
    }
}
