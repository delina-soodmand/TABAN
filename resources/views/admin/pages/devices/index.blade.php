@extends('admin.layouts.master')

@section('title', 'دستگاه‌ها و نگهداری')
@section('page_title', 'دستگاه‌ها و نگهداری')
@section('page_subtitle', 'تجهیزات تصویربرداری (devices) و سوابق سرویس و تعمیر (device_maintenance_records)')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };
  @endphp

  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="کل دستگاه‌ها" :value="$devicesCount" meta="ثبت‌شده در سامانه" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="دستگاه‌های فعال" :value="$activeDevicesCount" meta="آمادهٔ سرویس‌دهی" />
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="نگهداری‌های باز" :value="$activeMaintenanceCount" meta="برنامه‌ریزی‌شده یا در دست تعمیر" />
    </div>
  </div>

  <form method="GET" action="{{ route('admin.devices.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label small text-muted mb-1" for="devices-q">جستجو</label>
        <input type="text" id="devices-q" name="q" value="{{ $search }}" class="form-control" placeholder="نام، کد، سریال، سازنده یا مدل">
      </div>
      <div class="col-6 col-md-4">
        <label class="form-label small text-muted mb-1" for="devices-type">نوع دستگاه</label>
        <select id="devices-type" name="type" class="form-select">
          <option value="">همه انواع</option>
          @foreach($typeLabels as $value => $label)
            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال فیلتر</button>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">دستگاه‌ها ({{ $devices->total() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>کد</th>
            <th>نام دستگاه</th>
            <th>نوع</th>
            <th>شعبه</th>
            <th>سازنده / مدل</th>
            <th>ظرفیت / نوبت</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($devices as $device)
            <tr>
              <td class="fw-bold" dir="ltr">{{ $device->code }}</td>
              <td>
                <div class="fw-semibold">{{ $device->name }}</div>
                @if($device->serial_number)
                  <small class="text-muted" dir="ltr">{{ $device->serial_number }}</small>
                @endif
              </td>
              <td>{{ $typeLabels[$device->type] ?? $device->type }}</td>
              <td>{{ $device->clinic_branch->name ?? '—' }}</td>
              <td>
                <div>{{ $device->manufacturer ?: '—' }}</div>
                <small class="text-muted">{{ $device->model ?: '' }}</small>
              </td>
              <td>
                <div>ظرفیت {{ $device->capacity_per_slot }}</div>
                <small class="text-muted">{{ $device->appointments_count }} نوبت</small>
              </td>
              <td>
                @if($device->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end">
                <form method="POST" action="{{ route('admin.devices.toggle', $device) }}">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $device->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="8" class="text-center text-muted py-5">دستگاهی با این فیلتر پیدا نشد.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($devices, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $devices->withQueryString()->links() }}
      </div>
    @endif
  </div>

  <div class="surface-card p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">آخرین سوابق سرویس و تعمیر ({{ $maintenanceRecords->count() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>دستگاه</th>
            <th>عنوان</th>
            <th>نوع</th>
            <th>شروع</th>
            <th>پایان</th>
            <th>هزینه (تومان)</th>
            <th>وضعیت</th>
          </tr>
        </thead>
        <tbody>
          @forelse($maintenanceRecords as $record)
            <tr>
              <td>{{ $record->device->name ?? '—' }}</td>
              <td>
                <div class="fw-semibold small">{{ $record->title }}</div>
                <small class="text-muted">{{ $record->vendor ?: '' }}</small>
              </td>
              <td>{{ $maintenanceTypeLabels[$record->type] ?? $record->type }}</td>
              <td>{{ $formatDate($record->starts_at, 'Y/m/d H:i') }}</td>
              <td>{{ $formatDate($record->ends_at, 'Y/m/d H:i') }}</td>
              <td>
                @if($record->cost !== null)
                  {{ number_format((int) round(((float) $record->cost) / 10)) }}
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td><x-admin.status-badge :status="$record->status" type="maintenance" /></td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-4">هنوز سابقهٔ نگهداری ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
