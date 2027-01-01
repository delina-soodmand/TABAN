@extends('admin.layouts.master')

@section('title', 'دستگاه‌ها و نگهداری')
@section('page_title', 'دستگاه‌ها و نگهداری')
@section('page_subtitle', 'تجهیزات تصویربرداری (devices) و سوابق سرویس و تعمیر (device_maintenance_records) — افزودن، ویرایش، حذف و ثبت سابقهٔ نگهداری')

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@php
  $staffUser = auth('staff')->user();
  $canManageDevices = $staffUser && method_exists($staffUser, 'hasPermission') && $staffUser->hasPermission('devices.manage');
  $canManageMaintenance = $staffUser && method_exists($staffUser, 'hasPermission')
    && ($staffUser->hasPermission('devices.maintenance') || $staffUser->hasPermission('devices.manage'));
@endphp

@section('page_actions')
  @if($canManageDevices)
    <a href="#deviceCreateCard" class="btn btn-taban-primary">+ دستگاه جدید</a>
  @endif
@endsection

@section('content')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('devices.manage');
    $canMaintenance = $staff && method_exists($staff, 'hasPermission')
      && ($staff->hasPermission('devices.maintenance') || $staff->hasPermission('devices.manage'));

    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $toJalali = static function ($value): string {
      return \App\Support\JalaliDate::toJalaliString($value, 'Y/m/d');
    };

    $timePart = static function ($value): string {
      if (! $value) {
        return '';
      }

      if ($value instanceof \DateTimeInterface) {
        return $value->format('H:i');
      }

      return substr((string) $value, 0, 5);
    };

    $toTomanValue = static function ($rial): string {
      if ($rial === null || $rial === '') {
        return '';
      }

      return (string) (int) round(((float) $rial) / 10);
    };

    $openDeviceEditId = old('form_name') === 'device_update' ? (int) old('device_id') : 0;
    $oldDeviceCreate = old('form_name') === 'device_create';
    $openMaintCreateDeviceId = old('form_name') === 'maintenance_create' ? (int) old('device_id') : 0;
    $openMaintEditId = old('form_name') === 'maintenance_update' ? (int) old('maintenance_record_id') : 0;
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

            @if($canManage || $canMaintenance)
              @php
                $isDeviceOpen = $openDeviceEditId === (int) $device->id;
                $isMaintCreateOpen = $openMaintCreateDeviceId === (int) $device->id;

                $val = static function (string $key, $default) use ($isDeviceOpen) {
                    return $isDeviceOpen ? old($key, $default) : $default;
                };

                $mval = static function (string $key, $default) use ($isMaintCreateOpen) {
                    return $isMaintCreateOpen ? old($key, $default) : $default;
                };

                $deviceTypeValue = (string) $val('type', $device->type ?: 'other');
                $deviceBranchValue = (string) $val('clinic_branch_id', $device->clinic_branch_id);
                $deviceActiveValue = (string) $val('is_active', $device->is_active ? '1' : '0');
                $deviceJalaliValue = (string) $val('commissioned_at_jalali', $toJalali($device->commissioned_at));
                $deviceGregorianValue = (string) $val('commissioned_at', $device->commissioned_at?->format('Y-m-d'));
                $maintTypeValue = (string) $mval('type', 'preventive');
                $maintStatusValue = (string) $mval('status', 'planned');
              @endphp
              <tr>
                <td colspan="8" class="border-0 pt-0">
                  @if($canManage)
                    <details @if($isDeviceOpen) open @endif>
                      <summary class="small fw-semibold" style="cursor: pointer;">ویرایش یا حذف دستگاه «{{ $device->name }}»</summary>

                      <form method="POST" action="{{ route('admin.devices.update', $device) }}" class="row g-3 mt-2">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="form_name" value="device_update">
                        <input type="hidden" name="device_id" value="{{ $device->id }}">

                        <div class="col-12 col-md-4">
                          <label for="device-name-{{ $device->id }}" class="form-label small text-muted mb-1">نام دستگاه (الزامی)</label>
                          <input type="text"
                                 id="device-name-{{ $device->id }}"
                                 name="name"
                                 value="{{ $val('name', $device->name) }}"
                                 class="form-control @error('name') is-invalid @enderror"
                                 maxlength="255"
                                 required>
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="device-code-{{ $device->id }}" class="form-label small text-muted mb-1">کد دستگاه (یکتا، الزامی)</label>
                          <input type="text"
                                 id="device-code-{{ $device->id }}"
                                 name="code"
                                 value="{{ $val('code', $device->code) }}"
                                 class="form-control @error('code') is-invalid @enderror"
                                 dir="ltr"
                                 maxlength="100"
                                 required>
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="device-type-{{ $device->id }}" class="form-label small text-muted mb-1">نوع دستگاه</label>
                          <select id="device-type-{{ $device->id }}" name="type" class="form-select @error('type') is-invalid @enderror" required>
                            @foreach($typeLabels as $value => $label)
                              <option value="{{ $value }}" @selected($deviceTypeValue === $value)>{{ $label }}</option>
                            @endforeach
                          </select>
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="device-branch-{{ $device->id }}" class="form-label small text-muted mb-1">شعبه</label>
                          <select id="device-branch-{{ $device->id }}" name="clinic_branch_id" class="form-select @error('clinic_branch_id') is-invalid @enderror">
                            <option value="" @selected($deviceBranchValue === '')>— بدون شعبه —</option>
                            @foreach($branches as $branch)
                              <option value="{{ $branch->id }}" @selected($deviceBranchValue === (string) $branch->id)>{{ $branch->name }}@if(! $branch->is_active) (غیرفعال)@endif</option>
                            @endforeach
                          </select>
                        </div>

                        <div class="col-6 col-md-2">
                          <input type="hidden" name="is_active" value="0">
                          <div class="form-check mt-4 pt-1">
                            <input type="checkbox"
                                   class="form-check-input"
                                   id="device-active-{{ $device->id }}"
                                   name="is_active"
                                   value="1"
                                   @checked($deviceActiveValue === '1')>
                            <label class="form-check-label small" for="device-active-{{ $device->id }}">دستگاه فعال است</label>
                          </div>
                        </div>

                        <div class="col-6 col-md-3">
                          <label for="device-manufacturer-{{ $device->id }}" class="form-label small text-muted mb-1">سازنده (اختیاری)</label>
                          <input type="text"
                                 id="device-manufacturer-{{ $device->id }}"
                                 name="manufacturer"
                                 value="{{ $val('manufacturer', $device->manufacturer) }}"
                                 class="form-control @error('manufacturer') is-invalid @enderror"
                                 maxlength="255"
                                 placeholder="مثلاً Siemens">
                        </div>

                        <div class="col-6 col-md-3">
                          <label for="device-model-{{ $device->id }}" class="form-label small text-muted mb-1">مدل (اختیاری)</label>
                          <input type="text"
                                 id="device-model-{{ $device->id }}"
                                 name="model"
                                 value="{{ $val('model', $device->model) }}"
                                 class="form-control @error('model') is-invalid @enderror"
                                 dir="ltr"
                                 maxlength="255"
                                 placeholder="Magnetom Avanto">
                        </div>

                        <div class="col-6 col-md-3">
                          <label for="device-serial-{{ $device->id }}" class="form-label small text-muted mb-1">شماره سریال (اختیاری، یکتا)</label>
                          <input type="text"
                                 id="device-serial-{{ $device->id }}"
                                 name="serial_number"
                                 value="{{ $val('serial_number', $device->serial_number) }}"
                                 class="form-control @error('serial_number') is-invalid @enderror"
                                 dir="ltr"
                                 maxlength="100">
                        </div>

                        <div class="col-6 col-md-3">
                          <label for="device-capacity-{{ $device->id }}" class="form-label small text-muted mb-1">ظرفیت هر نوبت (نفر)</label>
                          <input type="number"
                                 id="device-capacity-{{ $device->id }}"
                                 name="capacity_per_slot"
                                 value="{{ $val('capacity_per_slot', (int) $device->capacity_per_slot) }}"
                                 class="form-control @error('capacity_per_slot') is-invalid @enderror"
                                 min="1"
                                 max="65535"
                                 dir="ltr"
                                 required>
                        </div>

                        <div class="col-12 col-md-4">
                          <label for="device-commissioned-jalali-{{ $device->id }}" class="form-label small text-muted mb-1">تاریخ بهره‌برداری — شمسی (اختیاری)</label>
                          <input type="text"
                                 id="device-commissioned-jalali-{{ $device->id }}"
                                 name="commissioned_at_jalali"
                                 value="{{ $deviceJalaliValue }}"
                                 class="form-control jalali-picker-input @error('commissioned_at') is-invalid @enderror"
                                 data-jalali-picker
                                 data-target="#device-commissioned-{{ $device->id }}"
                                 autocomplete="off"
                                 placeholder="۱۴۰۵/۱۰/۱۱">
                          <input type="hidden" id="device-commissioned-{{ $device->id }}" name="commissioned_at" value="{{ $deviceGregorianValue }}">
                        </div>

                        <div class="col-12">
                          <label for="device-notes-{{ $device->id }}" class="form-label small text-muted mb-1">یادداشت (اختیاری)</label>
                          <textarea id="device-notes-{{ $device->id }}"
                                    name="notes"
                                    rows="2"
                                    class="form-control @error('notes') is-invalid @enderror"
                                    maxlength="5000">{{ $val('notes', $device->notes) }}</textarea>
                        </div>

                        <div class="col-12">
                          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ذخیرهٔ تغییرات دستگاه</button>
                          <span class="text-muted small ms-2">
                            @if((int) $device->appointments_count > 0 || (int) $device->device_maintenance_records_count > 0)
                              این دستگاه نوبت یا سابقهٔ نگهداری دارد و حذف نمی‌شود؛ برای کنار گذاشتنش آن را غیرفعال کنید.
                            @else
                              حذف دستگاه به‌صورت نرم (soft delete) انجام می‌شود و فقط برای دستگاه بدون نوبت، ساعت کاری و سابقهٔ نگهداری مجاز است.
                            @endif
                          </span>
                        </div>
                      </form>

                      <form method="POST"
                            action="{{ route('admin.devices.destroy', $device) }}"
                            class="mt-2"
                            onsubmit="return confirm('این دستگاه حذف شود؟ دستگاه‌های دارای نوبت، ساعت کاری یا سابقهٔ نگهداری حذف نمی‌شوند.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف دستگاه</button>
                      </form>
                    </details>
                  @endif

                  @if($canMaintenance)
                    <details @if($isMaintCreateOpen) open @endif class="mt-2">
                      <summary class="small fw-semibold" style="cursor: pointer;">ثبت سابقهٔ نگهداری / تعمیر برای «{{ $device->name }}»</summary>

                      <form method="POST" action="{{ route('admin.devices.maintenance.store', $device) }}" class="row g-3 mt-2">
                        @csrf
                        <input type="hidden" name="form_name" value="maintenance_create">
                        <input type="hidden" name="device_id" value="{{ $device->id }}">

                        <div class="col-12 col-md-4">
                          <label for="maint-title-{{ $device->id }}" class="form-label small text-muted mb-1">عنوان (الزامی)</label>
                          <input type="text"
                                 id="maint-title-{{ $device->id }}"
                                 name="title"
                                 value="{{ $mval('title', '') }}"
                                 class="form-control @error('title') is-invalid @enderror"
                                 maxlength="255"
                                 placeholder="مثلاً سرویس دوره‌ای شش‌ماهه"
                                 required>
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="maint-type-{{ $device->id }}" class="form-label small text-muted mb-1">نوع سرویس</label>
                          <select id="maint-type-{{ $device->id }}" name="type" class="form-select @error('type') is-invalid @enderror" required>
                            @foreach($maintenanceTypeLabels as $value => $label)
                              <option value="{{ $value }}" @selected($maintTypeValue === $value)>{{ $label }}</option>
                            @endforeach
                          </select>
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="maint-status-{{ $device->id }}" class="form-label small text-muted mb-1">وضعیت</label>
                          <select id="maint-status-{{ $device->id }}" name="status" class="form-select @error('status') is-invalid @enderror" required>
                            @foreach($maintenanceStatusLabels as $value => $label)
                              <option value="{{ $value }}" @selected($maintStatusValue === $value)>{{ $label }}</option>
                            @endforeach
                          </select>
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="maint-vendor-{{ $device->id }}" class="form-label small text-muted mb-1">شرکت/فروشنده (اختیاری)</label>
                          <input type="text"
                                 id="maint-vendor-{{ $device->id }}"
                                 name="vendor"
                                 value="{{ $mval('vendor', '') }}"
                                 class="form-control @error('vendor') is-invalid @enderror"
                                 maxlength="255">
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="maint-cost-{{ $device->id }}" class="form-label small text-muted mb-1">هزینه (تومان، اختیاری)</label>
                          <input type="text"
                                 id="maint-cost-{{ $device->id }}"
                                 name="cost_toman"
                                 value="{{ $mval('cost_toman', '') }}"
                                 class="form-control @error('cost_toman') is-invalid @enderror"
                                 dir="ltr"
                                 inputmode="numeric"
                                 placeholder="مثلاً 500000">
                        </div>

                        <div class="col-6 col-md-3">
                          <label for="maint-starts-jalali-{{ $device->id }}" class="form-label small text-muted mb-1">تاریخ شروع — شمسی (الزامی)</label>
                          <input type="text"
                                 id="maint-starts-jalali-{{ $device->id }}"
                                 name="starts_at_jalali"
                                 value="{{ $mval('starts_at_jalali', '') }}"
                                 class="form-control jalali-picker-input @error('starts_at') is-invalid @enderror"
                                 data-jalali-picker
                                 data-target="#maint-starts-{{ $device->id }}"
                                 autocomplete="off"
                                 placeholder="۱۴۰۵/۱۰/۱۱"
                                 required>
                          <input type="hidden" id="maint-starts-{{ $device->id }}" name="starts_at" value="{{ $mval('starts_at', '') }}">
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="maint-starts-time-{{ $device->id }}" class="form-label small text-muted mb-1">ساعت شروع (اختیاری)</label>
                          <input type="time"
                                 id="maint-starts-time-{{ $device->id }}"
                                 name="starts_at_time"
                                 value="{{ $mval('starts_at_time', '') }}"
                                 class="form-control @error('starts_at_time') is-invalid @enderror"
                                 dir="ltr">
                        </div>

                        <div class="col-6 col-md-3">
                          <label for="maint-ends-jalali-{{ $device->id }}" class="form-label small text-muted mb-1">تاریخ پایان — شمسی (اختیاری)</label>
                          <input type="text"
                                 id="maint-ends-jalali-{{ $device->id }}"
                                 name="ends_at_jalali"
                                 value="{{ $mval('ends_at_jalali', '') }}"
                                 class="form-control jalali-picker-input @error('ends_at') is-invalid @enderror"
                                 data-jalali-picker
                                 data-target="#maint-ends-{{ $device->id }}"
                                 autocomplete="off"
                                 placeholder="۱۴۰۵/۱۰/۱۱">
                          <input type="hidden" id="maint-ends-{{ $device->id }}" name="ends_at" value="{{ $mval('ends_at', '') }}">
                        </div>

                        <div class="col-6 col-md-2">
                          <label for="maint-ends-time-{{ $device->id }}" class="form-label small text-muted mb-1">ساعت پایان (اختیاری)</label>
                          <input type="time"
                                 id="maint-ends-time-{{ $device->id }}"
                                 name="ends_at_time"
                                 value="{{ $mval('ends_at_time', '') }}"
                                 class="form-control @error('ends_at_time') is-invalid @enderror"
                                 dir="ltr">
                        </div>

                        <div class="col-12">
                          <label for="maint-description-{{ $device->id }}" class="form-label small text-muted mb-1">توضیحات (اختیاری)</label>
                          <textarea id="maint-description-{{ $device->id }}"
                                    name="description"
                                    rows="2"
                                    class="form-control @error('description') is-invalid @enderror"
                                    maxlength="5000">{{ $mval('description', '') }}</textarea>
                        </div>

                        <div class="col-12">
                          <div class="form-text mb-2">
                            تاریخ‌ها شمسی یا میلادی پذیرفته می‌شوند؛ اگر ساعت خالی بماند ۰۰:۰۰ در نظر گرفته می‌شود. هزینه به تومان وارد و هنگام ذخیره به ریال (×۱۰) تبدیل می‌شود.
                          </div>
                          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ثبت سابقهٔ نگهداری</button>
                        </div>
                      </form>
                    </details>
                  @endif
                </td>
              </tr>
            @endif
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

  @if($canManage)
    <div class="surface-card mb-3" id="deviceCreateCard">
      <details @if($oldDeviceCreate) open @endif>
        <summary class="fw-bold" style="cursor: pointer;">افزودن دستگاه جدید</summary>

        <form method="POST" action="{{ route('admin.devices.store') }}" class="row g-3 mt-2">
          @csrf
          <input type="hidden" name="form_name" value="device_create">

          <div class="col-12 col-md-4">
            <label for="new-device-name" class="form-label small text-muted mb-1">نام دستگاه (الزامی)</label>
            <input type="text"
                   id="new-device-name"
                   name="name"
                   value="{{ $oldDeviceCreate ? old('name') : '' }}"
                   class="form-control @error('name') is-invalid @enderror"
                   maxlength="255"
                   placeholder="مثلاً دستگاه MRI شماره ۲"
                   required>
            @error('name')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <label for="new-device-code" class="form-label small text-muted mb-1">کد دستگاه (یکتا، الزامی)</label>
            <input type="text"
                   id="new-device-code"
                   name="code"
                   value="{{ $oldDeviceCreate ? old('code') : '' }}"
                   class="form-control @error('code') is-invalid @enderror"
                   dir="ltr"
                   maxlength="100"
                   placeholder="MRI-02"
                   required>
            @error('code')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <label for="new-device-type" class="form-label small text-muted mb-1">نوع دستگاه</label>
            <select id="new-device-type" name="type" class="form-select @error('type') is-invalid @enderror" required>
              @foreach($typeLabels as $value => $label)
                <option value="{{ $value }}" @selected(($oldDeviceCreate ? old('type', 'other') : 'other') === $value)>{{ $label }}</option>
              @endforeach
            </select>
            @error('type')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <label for="new-device-branch" class="form-label small text-muted mb-1">شعبه</label>
            <select id="new-device-branch" name="clinic_branch_id" class="form-select @error('clinic_branch_id') is-invalid @enderror">
              <option value="" @selected(($oldDeviceCreate ? old('clinic_branch_id') : '') === '')>— بدون شعبه —</option>
              @foreach($branches as $branch)
                <option value="{{ $branch->id }}" @selected((string) ($oldDeviceCreate ? old('clinic_branch_id') : '') === (string) $branch->id)>{{ $branch->name }}@if(! $branch->is_active) (غیرفعال)@endif</option>
              @endforeach
            </select>
            @error('clinic_branch_id')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check mt-4 pt-1">
              <input type="checkbox"
                     class="form-check-input"
                     id="new-device-active"
                     name="is_active"
                     value="1"
                     @checked(! $oldDeviceCreate || (string) old('is_active', '1') === '1')>
              <label class="form-check-label small" for="new-device-active">دستگاه فعال است</label>
            </div>
          </div>

          <div class="col-6 col-md-3">
            <label for="new-device-manufacturer" class="form-label small text-muted mb-1">سازنده (اختیاری)</label>
            <input type="text"
                   id="new-device-manufacturer"
                   name="manufacturer"
                   value="{{ $oldDeviceCreate ? old('manufacturer') : '' }}"
                   class="form-control @error('manufacturer') is-invalid @enderror"
                   maxlength="255"
                   placeholder="مثلاً Siemens">
            @error('manufacturer')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-device-model" class="form-label small text-muted mb-1">مدل (اختیاری)</label>
            <input type="text"
                   id="new-device-model"
                   name="model"
                   value="{{ $oldDeviceCreate ? old('model') : '' }}"
                   class="form-control @error('model') is-invalid @enderror"
                   dir="ltr"
                   maxlength="255"
                   placeholder="Magnetom Avanto">
            @error('model')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-device-serial" class="form-label small text-muted mb-1">شماره سریال (اختیاری، یکتا)</label>
            <input type="text"
                   id="new-device-serial"
                   name="serial_number"
                   value="{{ $oldDeviceCreate ? old('serial_number') : '' }}"
                   class="form-control @error('serial_number') is-invalid @enderror"
                   dir="ltr"
                   maxlength="100">
            @error('serial_number')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-device-capacity" class="form-label small text-muted mb-1">ظرفیت هر نوبت (نفر)</label>
            <input type="number"
                   id="new-device-capacity"
                   name="capacity_per_slot"
                   value="{{ $oldDeviceCreate ? old('capacity_per_slot', '1') : '1' }}"
                   class="form-control @error('capacity_per_slot') is-invalid @enderror"
                   min="1"
                   max="65535"
                   dir="ltr"
                   required>
            @error('capacity_per_slot')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12 col-md-4">
            <label for="new-device-commissioned-jalali" class="form-label small text-muted mb-1">تاریخ بهره‌برداری — شمسی (اختیاری)</label>
            <input type="text"
                   id="new-device-commissioned-jalali"
                   name="commissioned_at_jalali"
                   value="{{ $oldDeviceCreate ? old('commissioned_at_jalali') : '' }}"
                   class="form-control jalali-picker-input @error('commissioned_at') is-invalid @enderror"
                   data-jalali-picker
                   data-target="#new-device-commissioned"
                   autocomplete="off"
                   placeholder="۱۴۰۵/۱۰/۱۱">
            <input type="hidden" id="new-device-commissioned" name="commissioned_at" value="{{ $oldDeviceCreate ? old('commissioned_at') : '' }}">
            @error('commissioned_at')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
            <div class="form-text">تقویم شمسی آفلاین است؛ سرور هم تاریخ شمسی و هم میلادی را می‌پذیرد.</div>
          </div>

          <div class="col-12">
            <label for="new-device-notes" class="form-label small text-muted mb-1">یادداشت (اختیاری)</label>
            <textarea id="new-device-notes"
                      name="notes"
                      rows="2"
                      class="form-control @error('notes') is-invalid @enderror"
                      maxlength="5000">{{ $oldDeviceCreate ? old('notes') : '' }}</textarea>
            @error('notes')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12">
            <button type="submit" class="btn btn-taban-primary">ثبت دستگاه</button>
            <span class="text-muted small ms-2">کد دستگاه و شماره سریال باید یکتا باشند.</span>
          </div>
        </form>
      </details>
    </div>
  @endif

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
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($maintenanceRecords as $record)
            @php
              $recordStatusValue = $record->status instanceof \BackedEnum ? $record->status->value : (string) $record->status;
            @endphp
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
              <td class="text-end">
                @if($canMaintenance)
                  @php
                    $isRecordOpen = $openMaintEditId === (int) $record->id;
                    $rval = static function (string $key, $default) use ($isRecordOpen) {
                        return $isRecordOpen ? old($key, $default) : $default;
                    };
                    $recordTypeValue = (string) $rval('type', $record->type ?: 'preventive');
                    $recordStatusDefault = (string) $rval('status', $recordStatusValue);
                  @endphp
                  <details @if($isRecordOpen) open @endif>
                    <summary class="small fw-semibold" style="cursor: pointer;">تغییر وضعیت / ویرایش</summary>

                    <form method="POST" action="{{ route('admin.devices.maintenance.status', $record) }}" class="mt-2 text-start" style="min-width: 300px;">
                      @csrf
                      @method('PATCH')
                      <input type="hidden" name="form_name" value="maintenance_update">
                      <input type="hidden" name="maintenance_record_id" value="{{ $record->id }}">

                      <div class="row g-2">
                        <div class="col-12">
                          <label for="record-status-{{ $record->id }}" class="form-label small text-muted mb-1">وضعیت (الزامی)</label>
                          <select id="record-status-{{ $record->id }}" name="status" class="form-select form-select-sm @error('status') is-invalid @enderror" required>
                            @foreach($maintenanceStatusLabels as $value => $label)
                              <option value="{{ $value }}" @selected($recordStatusDefault === $value)>{{ $label }}</option>
                            @endforeach
                          </select>
                        </div>

                        <div class="col-12">
                          <label for="record-title-{{ $record->id }}" class="form-label small text-muted mb-1">عنوان</label>
                          <input type="text"
                                 id="record-title-{{ $record->id }}"
                                 name="title"
                                 value="{{ $rval('title', $record->title) }}"
                                 class="form-control form-control-sm @error('title') is-invalid @enderror"
                                 maxlength="255"
                                 required>
                        </div>

                        <div class="col-6">
                          <label for="record-type-{{ $record->id }}" class="form-label small text-muted mb-1">نوع سرویس</label>
                          <select id="record-type-{{ $record->id }}" name="type" class="form-select form-select-sm @error('type') is-invalid @enderror" required>
                            @foreach($maintenanceTypeLabels as $value => $label)
                              <option value="{{ $value }}" @selected($recordTypeValue === $value)>{{ $label }}</option>
                            @endforeach
                          </select>
                        </div>

                        <div class="col-6">
                          <label for="record-vendor-{{ $record->id }}" class="form-label small text-muted mb-1">شرکت/فروشنده</label>
                          <input type="text"
                                 id="record-vendor-{{ $record->id }}"
                                 name="vendor"
                                 value="{{ $rval('vendor', $record->vendor) }}"
                                 class="form-control form-control-sm @error('vendor') is-invalid @enderror"
                                 maxlength="255">
                        </div>

                        <div class="col-6">
                          <label for="record-cost-{{ $record->id }}" class="form-label small text-muted mb-1">هزینه (تومان)</label>
                          <input type="text"
                                 id="record-cost-{{ $record->id }}"
                                 name="cost_toman"
                                 value="{{ $rval('cost_toman', $toTomanValue($record->cost)) }}"
                                 class="form-control form-control-sm @error('cost_toman') is-invalid @enderror"
                                 dir="ltr"
                                 inputmode="numeric">
                        </div>

                        <div class="col-6">
                          <label for="record-starts-time-{{ $record->id }}" class="form-label small text-muted mb-1">ساعت شروع</label>
                          <input type="time"
                                 id="record-starts-time-{{ $record->id }}"
                                 name="starts_at_time"
                                 value="{{ $rval('starts_at_time', $timePart($record->starts_at)) }}"
                                 class="form-control form-control-sm @error('starts_at_time') is-invalid @enderror"
                                 dir="ltr">
                        </div>

                        <div class="col-12">
                          <label for="record-starts-jalali-{{ $record->id }}" class="form-label small text-muted mb-1">تاریخ شروع — شمسی (الزامی)</label>
                          <input type="text"
                                 id="record-starts-jalali-{{ $record->id }}"
                                 name="starts_at_jalali"
                                 value="{{ $rval('starts_at_jalali', $toJalali($record->starts_at)) }}"
                                 class="form-control form-control-sm jalali-picker-input @error('starts_at') is-invalid @enderror"
                                 data-jalali-picker
                                 data-target="#record-starts-{{ $record->id }}"
                                 autocomplete="off"
                                 placeholder="۱۴۰۵/۱۰/۱۱"
                                 required>
                          <input type="hidden" id="record-starts-{{ $record->id }}" name="starts_at" value="{{ $rval('starts_at', $record->starts_at?->format('Y-m-d')) }}">
                        </div>

                        <div class="col-6">
                          <label for="record-ends-time-{{ $record->id }}" class="form-label small text-muted mb-1">ساعت پایان</label>
                          <input type="time"
                                 id="record-ends-time-{{ $record->id }}"
                                 name="ends_at_time"
                                 value="{{ $rval('ends_at_time', $timePart($record->ends_at)) }}"
                                 class="form-control form-control-sm @error('ends_at_time') is-invalid @enderror"
                                 dir="ltr">
                        </div>

                        <div class="col-6">
                          <label for="record-ends-jalali-{{ $record->id }}" class="form-label small text-muted mb-1">تاریخ پایان — شمسی (اختیاری)</label>
                          <input type="text"
                                 id="record-ends-jalali-{{ $record->id }}"
                                 name="ends_at_jalali"
                                 value="{{ $rval('ends_at_jalali', $toJalali($record->ends_at)) }}"
                                 class="form-control form-control-sm jalali-picker-input @error('ends_at') is-invalid @enderror"
                                 data-jalali-picker
                                 data-target="#record-ends-{{ $record->id }}"
                                 autocomplete="off"
                                 placeholder="۱۴۰۵/۱۰/۱۱">
                          <input type="hidden" id="record-ends-{{ $record->id }}" name="ends_at" value="{{ $rval('ends_at', $record->ends_at?->format('Y-m-d')) }}">
                        </div>

                        <div class="col-12">
                          <label for="record-description-{{ $record->id }}" class="form-label small text-muted mb-1">توضیحات</label>
                          <textarea id="record-description-{{ $record->id }}"
                                    name="description"
                                    rows="2"
                                    class="form-control form-control-sm @error('description') is-invalid @enderror"
                                    maxlength="5000">{{ $rval('description', $record->description) }}</textarea>
                        </div>

                        <div class="col-12">
                          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ذخیرهٔ سابقهٔ نگهداری</button>
                        </div>
                      </div>
                    </form>
                  </details>
                @else
                  <span class="text-muted small">—</span>
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="8" class="text-center text-muted py-4">هنوز سابقهٔ نگهداری ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
