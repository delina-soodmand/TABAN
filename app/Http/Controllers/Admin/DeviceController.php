<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\DeviceMaintenanceRecord;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Imaging devices (devices), their maintenance records and warranty alerts.
 *
 * devices.type enum: mri, ct, ultrasound, xray, mammography, other.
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

        return view('admin.pages.devices.index', array_merge([
            'devices' => $devices,
            'maintenanceRecords' => $maintenanceRecords,
            'search' => $search,
            'type' => $type,
            'typeLabels' => $this->typeLabels(),
            'maintenanceTypeLabels' => $this->maintenanceTypeLabels(),
            'activeMaintenanceCount' => $activeMaintenanceCount,
            'devicesCount' => $devicesCount,
            'activeDevicesCount' => $activeDevicesCount,
            'today' => $today,
        ], $this->adminLayoutData()));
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
}
