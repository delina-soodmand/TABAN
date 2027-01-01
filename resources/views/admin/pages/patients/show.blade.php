@extends('admin.layouts.master')

@section('title', 'پرونده بیمار ' . $patient->first_name . ' ' . $patient->last_name)
@section('page_title', $patient->first_name . ' ' . $patient->last_name)
@section('page_subtitle', 'شماره پرونده: ' . ($patient->patient_code ?: ('#' . $patient->id)))

@section('page_actions')
  @php
    $staff = auth('staff')->user();
    $can = function (string $permission) use ($staff): bool {
      return $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission($permission);
    };
    $canManage = $can('patients.manage');
    $canUpload = $can('imaging_results.upload');
  @endphp
  @if($can('appointments.create'))
    <a href="{{ route('admin.appointments.create', ['patient_id' => $patient->id]) }}" class="btn btn-taban-primary">+ ثبت نوبت برای این بیمار</a>
  @endif
  @if($canUpload)
    <a href="{{ route('admin.medical-records.create', ['patient_id' => $patient->id]) }}" class="btn btn-taban-primary">+ ثبت جواب برای این بیمار</a>
  @endif
  @if($canManage)
    <a href="{{ route('admin.patients.edit', $patient) }}" class="btn btn-taban-soft">ویرایش اطلاعات</a>
  @endif
  <a href="{{ route('admin.patients.index') }}" class="btn btn-taban-soft">فهرست بیماران</a>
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

  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="تعداد نوبت‌ها" :value="$appointmentsCount" meta="همهٔ نوبت‌های این بیمار" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="جواب‌ها و پرونده‌های پزشکی" :value="$recordsCount" meta="ثبت‌شده برای این بیمار" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="بیمه‌های ثبت‌شده" :value="$insurances->count()" meta="بیمه‌های تکمیلی بیمار" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="تاریخ ثبت پرونده" :value="$formatDate($patient->created_at, 'Y/m/d')" meta="در سامانه تابان" />
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-xl-5">
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">مشخصات بیمار</h2>
          @if($patient->trashed())
            <span class="status-pill status-neutral">بایگانی‌شده</span>
          @endif
          @if($patient->is_foreign ?? false)
            <span class="status-pill status-accent">اتباع خارجی</span>
          @endif
        </div>

        <div class="row g-3">
          <div class="col-12">
            <div class="text-muted small mb-1">نام و نام خانوادگی</div>
            <div class="fw-bold">{{ $patient->first_name }} {{ $patient->last_name }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">شماره پرونده</div>
            <div>{{ $patient->patient_code ?: '—' }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">جنسیت</div>
            <div>{{ $genders[$patient->gender] ?? $patient->gender }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">موبایل</div>
            <div dir="ltr">{{ $patient->phone ?: '—' }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">کد ملی</div>
            <div dir="ltr">{{ $patient->national_code ?: '—' }}</div>
          </div>
          @if($patient->is_foreign ?? false)
            <div class="col-6">
              <div class="text-muted small mb-1">شماره پاسپورت</div>
              <div dir="ltr" class="fw-bold">
                {{ $patient->passport_number ?: '—' }}
                <span class="status-pill status-accent ms-1">اتباع خارجی</span>
              </div>
            </div>
          @endif
          <div class="col-6">
            <div class="text-muted small mb-1">تلفن ثابت</div>
            <div dir="ltr">{{ $patient->landline ?: '—' }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">تاریخ تولد</div>
            <div>{{ $formatDate($patient->birth_date, 'Y/m/d') }}</div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">ایمیل</div>
            <div dir="ltr">{{ $patient->email ?: '—' }}</div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">شهر / استان</div>
            <div>{{ trim(($patient->city ?? '') . ' — ' . ($patient->province ?? ''), ' —') ?: '—' }}</div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">نشانی</div>
            <div>{{ $patient->address ?: '—' }}</div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">یادداشت عمومی</div>
            <div>{{ $patient->general_notes ?: '—' }}</div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">تأیید شماره موبایل</div>
            <div>
              @if($patient->phone_verified_at)
                <span class="status-pill status-ok">تأیید شده در {{ $formatDate($patient->phone_verified_at, 'Y/m/d') }}</span>
              @else
                <span class="status-pill status-neutral">هنوز با کد یک‌بارمصرف تأیید نشده</span>
              @endif
            </div>
          </div>
        </div>
      </div>

      <div class="surface-card">
        <div class="surface-card-header">
          <h2 class="surface-card-title">بیمه‌های بیمار</h2>
        </div>

        @forelse($insurances as $insurance)
          @php
            $company = $insurance->insurance_company;
          @endphp
          <div class="d-flex align-items-start justify-content-between gap-2 py-2 border-bottom">
            <div>
              <div class="fw-semibold small">{{ $company?->name ?? 'بیمهٔ نامشخص' }}</div>
              <div class="text-muted" style="font-size: 11.5px;">
                @if($insurance->policy_number)
                  شماره بیمه‌نامه: {{ $insurance->policy_number }} —
                @endif
                @if($insurance->insured_person_name)
                  نام بیمه‌شده: {{ $insurance->insured_person_name }}
                @endif
              </div>
              <div class="text-muted" style="font-size: 11.5px;">
                اعتبار: {{ $formatDate($insurance->valid_from, 'Y/m/d') }} تا {{ $formatDate($insurance->valid_until, 'Y/m/d') }}
              </div>
            </div>
            @if($insurance->is_primary)
              <span class="status-pill status-accent">بیمهٔ اصلی</span>
            @endif
          </div>
        @empty
          <div class="text-muted small py-2">هنوز بیمه‌ای برای این بیمار ثبت نشده است.</div>
        @endforelse
      </div>
    </div>

    <div class="col-12 col-xl-7">
      <div class="surface-card mb-3 p-0 overflow-hidden">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">آخرین نوبت‌های بیمار</h2>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>کد نوبت</th>
                <th>خدمت</th>
                <th>تاریخ</th>
                <th>وضعیت</th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              @forelse($appointments as $appointment)
                <tr>
                  <td class="fw-bold">{{ $appointment->booking_code }}</td>
                  <td>
                    <div>{{ $appointment->service->name ?? '—' }}</div>
                    <small class="text-muted">{{ $appointment->clinic_branch->name ?? '' }}</small>
                  </td>
                  <td>
                    <div>{{ $formatDate($appointment->starts_at, 'Y/m/d') }}</div>
                    <small class="text-muted">{{ $appointment->starts_at?->format('H:i') }}</small>
                  </td>
                  <td><x-admin.status-badge :status="$appointment->status" type="appointment" /></td>
                  <td class="text-end">
                    <a href="{{ route('admin.appointments.show', $appointment) }}" class="btn btn-taban-soft btn-sm py-1 px-2">جزئیات</a>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="5" class="text-center text-muted py-4">هنوز نوبتی برای این بیمار ثبت نشده است.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      <div class="surface-card p-0 overflow-hidden">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">آخرین جواب‌ها و پرونده‌های پزشکی</h2>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>عنوان</th>
                <th>نوع</th>
                <th>فایل‌ها</th>
                <th>وضعیت انتشار</th>
                <th class="text-end"></th>
              </tr>
            </thead>
            <tbody>
              @forelse($records as $record)
                <tr>
                  <td>
                    <div class="fw-semibold">{{ $record->title }}</div>
                    <small class="text-muted">{{ $formatDate($record->recorded_at ?? $record->created_at, 'Y/m/d') }}</small>
                  </td>
                  <td>{{ $record->record_type }}</td>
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
                  <td colspan="5" class="text-center text-muted py-4">هنوز جوابی برای این بیمار ثبت نشده است.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
@endsection
