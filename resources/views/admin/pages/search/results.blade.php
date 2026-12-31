@extends('admin.layouts.master')

@section('title', 'جستجوی سراسری')
@section('page_title', 'جستجوی سراسری')
@section('page_subtitle', 'جستجو در بیماران، نوبت‌ها و جواب‌ها بر اساس همان مجوزهای شما')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $totalResults = $patients->count() + $appointments->count() + $records->count();
  @endphp

  <form method="GET" action="{{ route('admin.search') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="global-q" class="form-label small text-muted mb-1">عبارت جستجو</label>
        <input type="search"
               id="global-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="کد نوبت، نام بیمار، موبایل، کد ملی، کد پرونده یا عنوان جواب">
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
      </div>
    </div>
  </form>

  @if($search === '')
    <div class="surface-card text-center text-muted py-5">
      عبارت مورد نظر را در کادر جستجوی بالای صفحه بنویسید تا در بیماران، نوبت‌ها و جواب‌ها جستجو شود.
    </div>
  @else
    <div class="surface-card mb-3">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="fw-bold">نتایج برای «{{ $search }}»</div>
        <div class="text-muted small">
          {{ $totalResults }} نتیجه (حداکثر {{ $limit }} مورد در هر بخش)
        </div>
      </div>
    </div>

    {{-- Patients --}}
    @if($canPatients)
      <div class="surface-card p-0 overflow-hidden mb-3">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">بیماران ({{ $patients->count() }})</h2>
          <a href="{{ route('admin.patients.index', ['q' => $search]) }}" class="small text-muted">جستجوی کامل در بیماران</a>
        </div>
        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>نام و نام خانوادگی</th>
                <th>موبایل</th>
                <th>کد ملی</th>
                <th>شماره پرونده</th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              @forelse($patients as $patient)
                <tr>
                  <td class="fw-semibold">{{ $patient->first_name }} {{ $patient->last_name }}</td>
                  <td dir="ltr">{{ $patient->phone }}</td>
                  <td dir="ltr">{{ $patient->national_code ?: '—' }}</td>
                  <td>{{ $patient->patient_code ?: ('#' . $patient->id) }}</td>
                  <td class="text-end">
                    <a href="{{ route('admin.patients.show', $patient) }}" class="btn btn-taban-soft btn-sm py-1 px-2">پرونده</a>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="5" class="text-center text-muted py-3">بیماری پیدا نشد.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    @endif

    {{-- Appointments --}}
    @if($canAppointments)
      <div class="surface-card p-0 overflow-hidden mb-3">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">نوبت‌ها ({{ $appointments->count() }})</h2>
          <a href="{{ route('admin.appointments.index', ['q' => $search]) }}" class="small text-muted">جستجوی کامل در نوبت‌ها</a>
        </div>
        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>کد نوبت</th>
                <th>بیمار</th>
                <th>خدمت</th>
                <th>زمان</th>
                <th>وضعیت</th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              @forelse($appointments as $appointment)
                <tr>
                  <td class="fw-bold" dir="ltr">{{ $appointment->booking_code }}</td>
                  <td>
                    <div>{{ $appointment->patient->first_name ?? '—' }} {{ $appointment->patient->last_name ?? '' }}</div>
                    <small class="text-muted" dir="ltr">{{ $appointment->patient->phone ?? '' }}</small>
                  </td>
                  <td>{{ $appointment->service->name ?? '—' }}</td>
                  <td>{{ $formatDate($appointment->starts_at) }}</td>
                  <td><x-admin.status-badge :status="$appointment->status" type="appointment" /></td>
                  <td class="text-end">
                    <a href="{{ route('admin.appointments.show', $appointment) }}" class="btn btn-taban-soft btn-sm py-1 px-2">جزئیات</a>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="6" class="text-center text-muted py-3">نوبتی پیدا نشد.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    @endif

    {{-- Medical records --}}
    @if($canRecords)
      <div class="surface-card p-0 overflow-hidden mb-3">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">جواب‌ها و پرونده‌های پزشکی ({{ $records->count() }})</h2>
          <a href="{{ route('admin.medical-records.index', ['q' => $search]) }}" class="small text-muted">جستجوی کامل در جواب‌ها</a>
        </div>
        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>عنوان</th>
                <th>بیمار</th>
                <th>فایل‌ها</th>
                <th>انتشار</th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              @forelse($records as $record)
                <tr>
                  <td class="fw-semibold">{{ $record->title }}</td>
                  <td>{{ $record->patient->first_name ?? '—' }} {{ $record->patient->last_name ?? '' }}</td>
                  <td>{{ $record->medical_record_files_count }} فایل</td>
                  <td>
                    @if($record->published_at)
                      <span class="status-pill status-ok">منتشر شده</span>
                    @else
                      <span class="status-pill status-warn">منتشر نشده</span>
                    @endif
                  </td>
                  <td class="text-end">
                    <a href="{{ route('admin.medical-records.show', $record) }}" class="btn btn-taban-soft btn-sm py-1 px-2">مشاهده</a>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="5" class="text-center text-muted py-3">جوابی پیدا نشد.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    @endif
  @endif
@endsection
