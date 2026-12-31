@extends('admin.layouts.master')

@section('title', 'داشبورد مدیریت')
@section('page_title', 'داشبورد کلینیک تابان')
@section('page_subtitle', 'خلاصه نوبت‌های امروز، تماس‌های در انتظار، جواب‌های آماده و وضعیت دستگاه‌ها')

@section('page_actions')
  <a href="{{ Route::has('admin.appointments.create') ? route('admin.appointments.create') : '#' }}" class="btn btn-taban-primary">
    + ثبت نوبت جدید
  </a>
  <a href="{{ Route::has('admin.medical-records.index') ? route('admin.medical-records.index') : '#' }}" class="btn btn-taban-soft">
    انتشار جواب تصویربرداری
  </a>
@endsection

@section('content')
  {{-- KPI Row --}}
  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="نوبت‌های امروز"
        :value="$stats['today_appointments'] ?? 0"
        :meta="($stats['checked_in'] ?? 0) . ' نفر پذیرش شده‌اند'"
        accent
      />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="در انتظار تماس پذیرش"
        :value="$stats['awaiting_call'] ?? 0"
        meta="نیازمند پیگیری تلفنی"
      />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="جواب‌های منتشرنشده"
        :value="$stats['unpublished_results'] ?? 0"
        meta="آماده بازبینی و انتشار"
      />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="پرداخت‌های امروز (تومان)"
        :value="number_format($stats['today_revenue'] ?? 0)"
        :meta="($stats['pending_refunds'] ?? 0) . ' درخواست استرداد باز'"
      />
    </div>
  </div>

  <div class="row g-3">
    {{-- Today's Appointment Queue --}}
    <div class="col-12 col-xl-8">
      <div class="surface-card h-100">
        <div class="surface-card-header">
          <h2 class="surface-card-title">صف نوبت‌های امروز</h2>
          <a href="{{ Route::has('admin.appointments.index') ? route('admin.appointments.index') : '#' }}" class="btn btn-taban-soft btn-sm">
            مشاهده همه ←
          </a>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>کد نوبت</th>
                <th>بیمار</th>
                <th>خدمت / دستگاه</th>
                <th>ساعت</th>
                <th>وضعیت</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              @forelse($todayAppointments ?? [] as $appointment)
                <tr>
                  <td class="fw-bold">{{ $appointment->booking_code }}</td>
                  <td>
                    <div>{{ $appointment->patient->first_name }} {{ $appointment->patient->last_name }}</div>
                    <small class="text-muted">{{ $appointment->patient->phone }}</small>
                  </td>
                  <td>
                    <div>{{ $appointment->service->name ?? '—' }}</div>
                    <small class="text-muted">{{ $appointment->device->name ?? 'بدون دستگاه' }}</small>
                  </td>
                  <td>{{ $appointment->starts_at?->format('H:i') }}</td>
                  <td><x-admin.status-badge :status="$appointment->status" type="appointment" /></td>
                  <td class="text-end">
                    <a href="{{ Route::has('admin.appointments.show') ? route('admin.appointments.show', $appointment) : '#' }}"
                       class="btn btn-taban-soft btn-sm py-1 px-2">جزئیات</a>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="6" class="text-center text-muted py-4">
                    هنوز نوبتی برای امروز ثبت نشده است.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>

    {{-- Device Maintenance & Alerts Column --}}
    <div class="col-12 col-xl-4">
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">وضعیت دستگاه‌ها و گارانتی</h2>
          <a href="{{ Route::has('admin.devices.index') ? route('admin.devices.index') : '#' }}" class="small text-muted">مدیریت</a>
        </div>

        @forelse($deviceAlerts ?? [] as $alert)
          <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div>
              <div class="fw-semibold" style="font-size: 13px;">{{ $alert->device->name }}</div>
              <div class="text-muted" style="font-size: 12px;">{{ $alert->title }}</div>
            </div>
            <x-admin.status-badge :status="$alert->status" type="maintenance" />
          </div>
        @empty
          <div class="text-muted small py-2">همه دستگاه‌ها در وضعیت عادی هستند.</div>
        @endforelse
      </div>

      <div class="surface-card">
        <h2 class="surface-card-title mb-3">دسترسی سریع</h2>
        <div class="d-grid gap-2">
          <a href="{{ Route::has('admin.patients.index') ? route('admin.patients.index') : '#' }}" class="btn btn-taban-soft text-start">🧑‍⚕️ جستجو و پرونده بیماران</a>
          <a href="{{ Route::has('admin.schedules.index') ? route('admin.schedules.index') : '#' }}" class="btn btn-taban-soft text-start">🕒 مدیریت ساعات کاری و تعطیلات</a>
          <a href="{{ Route::has('admin.forms.index') ? route('admin.forms.index') : '#' }}" class="btn btn-taban-soft text-start">📝 ویرایش فرم‌های پیش‌نیاز MRI/CT</a>
          <a href="{{ Route::has('admin.payments.index') ? route('admin.payments.index') : '#' }}" class="btn btn-taban-soft text-start">💳 پیگیری پرداخت‌ها و استرداد</a>
        </div>
      </div>
    </div>
  </div>
@endsection
