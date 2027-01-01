@extends('admin.layouts.master')

@section('title', 'مدیریت نوبت‌ها')
@section('page_title', 'نوبت‌ها و صف پذیرش')
@section('page_subtitle', 'فیلتر، تأیید تماس پذیرش، ثبت حضور و تغییر وضعیت نوبت‌ها')

@section('page_actions')
  <a href="{{ route('admin.appointments.calendar', array_filter(['clinic_branch_id' => request('branch_id')])) }}" class="btn btn-taban-soft">نمای تقویم</a>
  <a href="{{ route('admin.exports.appointments', request()->query()) }}" class="btn btn-taban-soft">خروجی اکسل (CSV)</a>
@endsection

@section('content')
  {{-- Status Filter Tabs (mapped directly to App\Enums\AppointmentStatus) --}}
  @php
    $statuses = [
      ''              => 'همه',
      'awaiting_call' => 'در انتظار تماس',
      'pending'       => 'در انتظار ثبت',
      'confirmed'     => 'تأیید شده',
      'checked_in'    => 'پذیرش شده',
      'in_progress'   => 'در حال انجام',
      'completed'     => 'تکمیل شده',
      'cancelled'     => 'لغو شده',
      'no_show'       => 'عدم مراجعه',
    ];
    $currentStatus = request('status', '');

    $sourceLabels = [
      'website' => 'وب‌سایت',
      'staff' => 'پذیرش (ثبت دستی)',
      'phone' => 'تماس تلفنی',
      'api' => 'سرویس بیرونی',
    ];
  @endphp

  <div class="filter-pills mb-3">
    @foreach($statuses as $key => $label)
      <a href="{{ request()->fullUrlWithQuery(['status' => $key ?: null, 'page' => null]) }}"
         class="filter-pill {{ $currentStatus === $key ? 'active' : '' }}">
        {{ $label }}
      </a>
    @endforeach
  </div>

  {{-- Search & Filter Bar --}}
  <form method="GET" action="{{ url()->current() }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small text-muted mb-1">جستجو</label>
        <input type="text"
               name="q"
               value="{{ request('q') }}"
               class="form-control"
               placeholder="کد نوبت، نام بیمار، موبایل، کد ملی یا کد پرونده">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small text-muted mb-1">دسته خدمت</label>
        <select name="category_id" class="form-select">
          <option value="">همه دسته‌ها</option>
          @foreach($categories ?? [] as $cat)
            <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small text-muted mb-1">شعبه</label>
        <select name="branch_id" class="form-select">
          <option value="">همه شعبه‌ها</option>
          @foreach($branches ?? [] as $branch)
            <option value="{{ $branch->id }}" @selected(request('branch_id') == $branch->id)>{{ $branch->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-12 col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال</button>
      </div>
    </div>
  </form>

  {{-- Appointments Table --}}
  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table id="appointmentsTable" class="table taban-table">
        <thead>
          <tr>
            <th>کد نوبت</th>
            <th>بیمار</th>
            <th>خدمت / پزشک</th>
            <th>تاریخ و ساعت</th>
            <th>منبع / تماس</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($appointments ?? [] as $appointment)
            <tr>
              <td class="fw-bold">
                {{ $appointment->booking_code }}
                @if($appointment->is_emergency_slot ?? false)
                  <span class="status-pill status-danger ms-1">🚨 اورژانسی</span>
                @endif
              </td>
              <td>
                <div>{{ $appointment->patient->first_name ?? '—' }} {{ $appointment->patient->last_name ?? '' }}</div>
                <small class="text-muted">{{ $appointment->patient->phone ?? '' }}</small>
              </td>
              <td>
                <div>{{ $appointment->service->name ?? '—' }}</div>
                <small class="text-muted">
                  {{-- doctor_profiles has no "title" column; specialty is the real column (Verified Fix #6) --}}
                  {{ $appointment->doctor_profile->specialty ?? '' }}
                  @if($appointment->doctor_profile && $appointment->doctor_profile->staff_user)
                    — {{ $appointment->doctor_profile->staff_user->name }}
                  @endif
                </small>
              </td>
              <td>
                <div>{{ function_exists('verta') ? verta($appointment->starts_at)->format('Y/m/d') : $appointment->starts_at?->format('Y-m-d') }}</div>
                <small class="text-muted">{{ $appointment->starts_at?->format('H:i') }} تا {{ $appointment->ends_at?->format('H:i') }}</small>
              </td>
              <td>
                <div class="small">{{ $sourceLabels[$appointment->booking_source] ?? (string) $appointment->booking_source }}</div>
                @if($appointment->phone_call_completed)
                  <span class="status-pill status-ok">تماس انجام شد</span>
                @else
                  <span class="status-pill status-warn">تماس لازم است</span>
                @endif
              </td>
              <td>
                <x-admin.status-badge :status="$appointment->status" type="appointment" />
              </td>
              <td class="text-end">
                <a href="{{ route('admin.appointments.show', $appointment) }}"
                   class="btn btn-taban-soft btn-sm py-1 px-2">بررسی</a>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">
                موردی با این فیلتر پیدا نشد.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(isset($appointments) && method_exists($appointments, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $appointments->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
