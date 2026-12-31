@extends('admin.layouts.master')

@section('title', 'بیماران')
@section('page_title', 'بیماران و بیمه‌ها')
@section('page_subtitle', 'جستجو بر اساس نام، موبایل، کد ملی و شماره پرونده — ثبت و ویرایش پرونده بیمار')

@section('page_actions')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('patients.manage');
  @endphp
  @if($canManage)
    <a href="{{ route('admin.patients.create') }}" class="btn btn-taban-primary">+ بیمار جدید</a>
  @endif
@endsection

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };
  @endphp

  {{-- Search & Filter --}}
  <form method="GET" action="{{ route('admin.patients.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-6">
        <label class="form-label small text-muted mb-1" for="patients-q">جستجو</label>
        <input type="text"
               id="patients-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="نام، نام خانوادگی، موبایل، کد ملی یا شماره پرونده">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small text-muted mb-1" for="patients-gender">جنسیت</label>
        <select id="patients-gender" name="gender" class="form-select">
          <option value="">همه</option>
          @foreach($genders as $value => $label)
            <option value="{{ $value }}" @selected($gender === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
        @if($search !== '' || $gender !== '')
          <a href="{{ route('admin.patients.index') }}" class="btn btn-taban-soft">پاک‌کردن</a>
        @endif
      </div>
    </div>
  </form>

  {{-- Patients Table --}}
  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>شماره پرونده</th>
            <th>نام و نام خانوادگی</th>
            <th>موبایل</th>
            <th>کد ملی</th>
            <th>جنسیت</th>
            <th>شهر</th>
            <th>نوبت / جواب</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($patients as $patient)
            <tr>
              <td class="fw-bold">{{ $patient->patient_code ?: ('#' . $patient->id) }}</td>
              <td>
                <div>{{ $patient->first_name }} {{ $patient->last_name }}</div>
                <small class="text-muted">ثبت: {{ $formatDate($patient->created_at, 'Y/m/d') }}</small>
              </td>
              <td dir="ltr">{{ $patient->phone }}</td>
              <td>
                @if($patient->national_code)
                  <span dir="ltr">{{ $patient->national_code }}</span>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td>{{ $genders[$patient->gender] ?? $patient->gender }}</td>
              <td>{{ $patient->city ?: '—' }}</td>
              <td>
                <span class="status-pill status-info">{{ $patient->appointments_count }} نوبت</span>
                <span class="status-pill status-neutral">{{ $patient->medical_records_count }} جواب</span>
              </td>
              <td class="text-end text-nowrap">
                <a href="{{ route('admin.patients.show', $patient) }}" class="btn btn-taban-soft btn-sm py-1 px-2">پرونده</a>
                @if($canManage)
                  <a href="{{ route('admin.patients.edit', $patient) }}" class="btn btn-taban-soft btn-sm py-1 px-2">ویرایش</a>
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="8" class="text-center text-muted py-5">
                بیمارانی با این جستجو پیدا نشد.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($patients, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $patients->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
