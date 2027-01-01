@extends('admin.layouts.master')

@section('title', 'ثبت نوبت جدید')
@section('page_title', 'ثبت نوبت جدید')
@section('page_subtitle', 'ثبت دستی نوبت برای پذیرش حضوری یا تماس تلفنی — تداخل زمانی، قیمت و وضعیت اولیه سمت سرور بررسی می‌شود')

@section('page_actions')
  <a href="{{ route('admin.appointments.index') }}" class="btn btn-taban-soft">بازگشت به فهرست نوبت‌ها</a>
  <a href="{{ route('admin.patients.create') }}" class="btn btn-taban-soft">ثبت بیمار جدید</a>
@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@section('content')
  @php
    $selectedPatientId = old('patient_id', $selectedPatient->id ?? null);
    $selectedBranchId = old('clinic_branch_id', $branches->first()->id ?? null);
    $selectedServiceId = old('service_id');
    $selectedDoctorId = old('doctor_profile_id');
    $selectedDeviceId = old('device_id');
    $selectedPolicyId = old('cancellation_policy_id', $policies->first()->id ?? null);
    $selectedSource = old('booking_source', 'staff');
    $selectedStatus = old('initial_status', 'confirmed');
    $selectedPriority = old('priority', 'normal');
    $selectedInsuranceId = old('patient_insurance_id');
    $selectedEmergency = (bool) old('is_emergency_slot', false);
    $depositOnly = $depositOnly ?? \App\Support\ClinicSettings::isDepositOnly();
    $emergencySlotsPerDay = $emergencySlotsPerDay ?? \App\Support\ClinicSettings::emergencySlotsPerDay();

    // Prefill the Jalali field from old('booking_date_jalali') or, if only the
    // hidden Gregorian old('booking_date') survived a validation redirect,
    // convert it to Jalali text (e.g. 1405/10/11).
    $bookingDateJalali = old('booking_date_jalali');
    if (! $bookingDateJalali && old('booking_date')) {
        $bookingDateJalali = \App\Support\JalaliDate::toJalaliString(old('booking_date'), 'Y/m/d');
    }
  @endphp

  {{-- ================= Step 1: find / select the patient ================= --}}
  <div class="surface-card mb-3">
    <div class="surface-card-header">
      <h2 class="surface-card-title">۱. انتخاب بیمار</h2>
      @if($selectedPatient)
        <span class="status-pill status-ok">بیمار انتخاب‌شده: {{ $selectedPatient->first_name }} {{ $selectedPatient->last_name }}</span>
      @endif
    </div>

    <form method="GET" action="{{ route('admin.appointments.create') }}" class="row g-2 align-items-end">
      <div class="col-12 col-md-8">
        <label for="patientSearch" class="form-label small text-muted mb-1">جستجوی بیمار (نام، نام خانوادگی، موبایل، کد ملی یا کد پرونده)</label>
        <input type="text"
               id="patientSearch"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="مثلاً ۰۹۱۲۱۲۳۴۵۶۷ یا علی رضایی">
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
        @if($search !== '')
          <a href="{{ route('admin.appointments.create') }}" class="btn btn-taban-soft">پاک‌کردن</a>
        @endif
      </div>
    </form>

    <div class="table-responsive mt-3">
      <table class="table taban-table mb-0">
        <thead>
          <tr>
            <th>کد پرونده</th>
            <th>نام و نام خانوادگی</th>
            <th>موبایل</th>
            <th>کد ملی</th>
            <th class="text-end">انتخاب</th>
          </tr>
        </thead>
        <tbody>
          @forelse($patientCandidates as $candidate)
            <tr class="{{ (string) $selectedPatientId === (string) $candidate->id ? 'table-active' : '' }}">
              <td class="fw-bold">{{ $candidate->patient_code ?? '—' }}</td>
              <td>{{ $candidate->first_name }} {{ $candidate->last_name }}</td>
              <td dir="ltr">{{ $candidate->phone }}</td>
              <td dir="ltr">{{ $candidate->national_code ?? '—' }}</td>
              <td class="text-end">
                <a href="{{ route('admin.appointments.create', array_filter(['q' => $search ?: null, 'patient_id' => $candidate->id])) }}"
                   class="btn btn-taban-soft btn-sm py-1 px-2">
                  {{ (string) $selectedPatientId === (string) $candidate->id ? '✓ انتخاب‌شده' : 'انتخاب' }}
                </a>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="5" class="text-center text-muted py-4">
                بیمار
                {{ $search !== '' ? 'ی با این مشخصات' : 'ی' }}
                پیدا نشد.
                <a href="{{ route('admin.patients.create') }}" class="fw-bold">ثبت بیمار جدید ←</a>
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if($patientCandidates->count() >= 30 && $search === '')
      <div class="small text-muted mt-2">فقط ۳۰ پرونده آخر نمایش داده شده است؛ برای پیدا کردن بیمار قدیمی‌تر جستجو کنید.</div>
    @endif
  </div>

  {{-- ================= Step 2: appointment details ================= --}}
  @if($depositOnly)
    <div class="alert alert-info py-2 small mb-3">
      حالت پرداخت کلینیک <strong>«فقط بیعانه» (deposit_only)</strong> است؛ در رزرو آنلاین تنها بیعانهٔ خدمت دریافت می‌شود و تخفیف ۲۰٪ اعمال نمی‌گردد.
    </div>
  @endif
  <form method="POST" action="{{ route('admin.appointments.store') }}" class="surface-card" id="adminAppointmentForm">
    @csrf

    <div class="surface-card-header">
      <h2 class="surface-card-title">۲. جزئیات نوبت</h2>
    </div>

    <div class="row g-3">
      {{-- Patient select --}}
      <div class="col-12 col-md-6">
        <label for="patient_id" class="form-label small text-muted mb-1">بیمار (الزامی)</label>
        <select id="patient_id" name="patient_id" class="form-select @error('patient_id') is-invalid @enderror" required>
          <option value="">انتخاب بیمار…</option>
          @foreach($patientCandidates as $candidate)
            <option value="{{ $candidate->id }}" @selected((string) $selectedPatientId === (string) $candidate->id)>
              {{ $candidate->first_name }} {{ $candidate->last_name }} — {{ $candidate->phone }}
              @if($candidate->patient_code) — پرونده {{ $candidate->patient_code }} @endif
            </option>
          @endforeach
        </select>
        @error('patient_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">اگر بیمار در فهرست بالا نیست، ابتدا جستجو کنید یا <a href="{{ route('admin.patients.create') }}">بیمار جدید ثبت کنید</a>.</div>
      </div>

      {{-- Branch --}}
      <div class="col-12 col-md-6">
        <label for="clinic_branch_id" class="form-label small text-muted mb-1">شعبه (الزامی)</label>
        <select id="clinic_branch_id" name="clinic_branch_id" class="form-select @error('clinic_branch_id') is-invalid @enderror" required>
          <option value="">انتخاب شعبه…</option>
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}" @selected((string) $selectedBranchId === (string) $branch->id)>
              {{ $branch->name }}
            </option>
          @endforeach
        </select>
        @error('clinic_branch_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Service --}}
      <div class="col-12 col-md-6">
        <label for="service_id" class="form-label small text-muted mb-1">خدمت تصویربرداری (الزامی)</label>
        <select id="service_id" name="service_id" class="form-select @error('service_id') is-invalid @enderror" required>
          <option value="">انتخاب خدمت…</option>
          @foreach($services as $service)
            <option value="{{ $service->id }}" @selected((string) $selectedServiceId === (string) $service->id)>
              {{ $service->name }}
              — {{ number_format((int) round(((float) $service->price) / 10)) }} تومان
              — {{ $service->duration_minutes }} دقیقه
              @if($service->requires_phone_call) — نیازمند تماس پذیرش @endif
            </option>
          @endforeach
        </select>
        @error('service_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        @if($services->isEmpty())
          <div class="text-danger small mt-1">هیچ خدمت فعالی تعریف نشده است؛ ابتدا از بخش «خدمات» حداقل یک خدمت بسازید یا از SampleBookingSeeder استفاده کنید.</div>
        @endif
      </div>

      {{-- Cancellation policy --}}
      <div class="col-12 col-md-6">
        <label for="cancellation_policy_id" class="form-label small text-muted mb-1">قانون لغو نوبت</label>
        <select id="cancellation_policy_id" name="cancellation_policy_id" class="form-select @error('cancellation_policy_id') is-invalid @enderror">
          <option value="">پیش‌فرض کلینیک (اولین قانون فعال)</option>
          @foreach($policies as $policy)
            <option value="{{ $policy->id }}" @selected((string) $selectedPolicyId === (string) $policy->id)>
              {{ $policy->name }} — لغو رایگان تا {{ $policy->free_cancellation_before_hours }} ساعت قبل
            </option>
          @endforeach
        </select>
        @error('cancellation_policy_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Doctor --}}
      <div class="col-12 col-md-6">
        <label for="doctor_profile_id" class="form-label small text-muted mb-1">پزشک (اختیاری)</label>
        <select id="doctor_profile_id" name="doctor_profile_id" class="form-select @error('doctor_profile_id') is-invalid @enderror">
          <option value="">بدون پزشک مشخص</option>
          @foreach($doctors as $doctor)
            <option value="{{ $doctor->id }}" @selected((string) $selectedDoctorId === (string) $doctor->id)>
              {{ $doctor->staff_user->name ?? ('پزشک #' . $doctor->id) }}
              @if($doctor->specialty) — {{ $doctor->specialty }} @endif
            </option>
          @endforeach
        </select>
        @error('doctor_profile_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Device --}}
      <div class="col-12 col-md-6">
        <label for="device_id" class="form-label small text-muted mb-1">دستگاه (اختیاری)</label>
        <select id="device_id" name="device_id" class="form-select @error('device_id') is-invalid @enderror">
          <option value="">بدون دستگاه مشخص</option>
          @foreach($devices as $device)
            <option value="{{ $device->id }}" @selected((string) $selectedDeviceId === (string) $device->id)>
              {{ $device->name }} ({{ $device->type }})
            </option>
          @endforeach
        </select>
        @error('device_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Date (Jalali / شمسی picker — offline, no CDN) --}}
      <div class="col-12 col-md-4">
        <label for="booking_date_jalali" class="form-label small text-muted mb-1">تاریخ نوبت — شمسی (الزامی)</label>
        <input type="text"
               id="booking_date_jalali"
               name="booking_date_jalali"
               value="{{ $bookingDateJalali }}"
               class="form-control @error('booking_date') is-invalid @enderror @error('booking_date_jalali') is-invalid @enderror"
               data-jalali-picker
               data-target="#booking_date"
               data-min-today="true"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱"
               required>
        <input type="hidden" id="booking_date" name="booking_date" value="{{ old('booking_date') }}">
        @error('booking_date')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        @error('booking_date_jalali')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">تاریخ به تقویم شمسی (مثلاً ۱۴۰۵/۱۰/۱۱) — روی کادر بزنید تا تقویم باز شود یا خودتان تاریخ را تایپ کنید.</div>
      </div>

      {{-- Start time --}}
      <div class="col-12 col-md-4">
        <label for="start_time" class="form-label small text-muted mb-1">ساعت شروع (الزامی)</label>
        <input type="time"
               id="start_time"
               name="start_time"
               value="{{ old('start_time') }}"
               class="form-control @error('start_time') is-invalid @enderror"
               required>
        @error('start_time')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">ساعت پایان به‌صورت خودکار از مدت خدمت محاسبه می‌شود.</div>
      </div>

      {{-- Priority --}}
      <div class="col-12 col-md-4">
        <label for="priority" class="form-label small text-muted mb-1">اولویت</label>
        <select id="priority" name="priority" class="form-select @error('priority') is-invalid @enderror">
          <option value="normal" @selected($selectedPriority === 'normal')>عادی</option>
          <option value="urgent" @selected($selectedPriority === 'urgent')>فوری</option>
          <option value="emergency" @selected($selectedPriority === 'emergency')>اورژانسی</option>
        </select>
        @error('priority')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Emergency priority slot (reception / ER referral) --}}
      <div class="col-12 col-md-4">
        <div class="form-check mt-4 pt-2">
          <input type="checkbox"
                 class="form-check-input @error('is_emergency_slot') is-invalid @enderror"
                 id="is_emergency_slot"
                 name="is_emergency_slot"
                 value="1"
                 @checked($selectedEmergency)>
          <label class="form-check-label fw-semibold" for="is_emergency_slot">
            نوبت اورژانسی (پذیرش)
          </label>
          @error('is_emergency_slot')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
          <div class="form-text">
            با تیک زدن این گزینه، نوبت با اولویت «فوری» ثبت می‌شود و در فهرست و تقویم با نشان «اورژانسی» نمایش داده می‌شود.
            ظرفیت اورژانسی روزانه: {{ \App\Support\PersianDigits::toPersian((string) $emergencySlotsPerDay) }} نوبت.
          </div>
        </div>
      </div>

      {{-- Booking source --}}
      <div class="col-12 col-md-4">
        <label for="booking_source" class="form-label small text-muted mb-1">منبع ثبت نوبت (الزامی)</label>
        <select id="booking_source" name="booking_source" class="form-select @error('booking_source') is-invalid @enderror" required>
          @foreach($bookingSources as $value => $label)
            <option value="{{ $value }}" @selected($selectedSource === $value)>{{ $label }}</option>
          @endforeach
        </select>
        @error('booking_source')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">تخفیف رزرو آنلاین ({{ number_format($defaultOnlineDiscountPercent) }}٪) فقط برای منبع «وب‌سایت» اعمال می‌شود؛ نوبت‌های تلفنی/حضوری بدون تخفیف ثبت می‌شوند.</div>
      </div>

      {{-- Initial status --}}
      <div class="col-12 col-md-4">
        <label for="initial_status" class="form-label small text-muted mb-1">وضعیت اولیه (الزامی)</label>
        <select id="initial_status" name="initial_status" class="form-select @error('initial_status') is-invalid @enderror" required>
          @foreach($initialStatuses as $value => $label)
            <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
          @endforeach
        </select>
        @error('initial_status')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">اگر خدمت انتخاب‌شده «نیازمند تماس پذیرش» باشد، وضعیت «تأیید شده» به‌صورت خودکار «در انتظار تماس پذیرش» ثبت می‌شود.</div>
      </div>

      {{-- Insurance --}}
      <div class="col-12 col-md-4">
        <label for="patient_insurance_id" class="form-label small text-muted mb-1">بیمه بیمار (اختیاری)</label>
        <select id="patient_insurance_id" name="patient_insurance_id" class="form-select @error('patient_insurance_id') is-invalid @enderror">
          <option value="">بدون بیمه — پرداخت آزاد</option>
          @foreach($patientInsurances as $insurance)
            <option value="{{ $insurance->id }}" @selected((string) $selectedInsuranceId === (string) $insurance->id)>
              {{ $insurance->insurance_company->name ?? 'بیمه' }}
              @if($insurance->policy_number) — {{ $insurance->policy_number }} @endif
            </option>
          @endforeach
        </select>
        @error('patient_insurance_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        @if(! $selectedPatient)
          <div class="form-text">برای نمایش بیمه‌های بیمار، ابتدا در بخش بالا بیمار را انتخاب کنید.</div>
        @elseif($patientInsurances->isEmpty())
          <div class="form-text">این بیمار بیمه ذخیره‌شده‌ای ندارد.</div>
        @endif
        <div class="form-text">
          برای نوبت بیمه‌ای، کد رهگیری نسخه/ارجاع یا در صورت ثبت استثنا، توضیح در «یادداشت داخلی پرسنل» الزامی است.
        </div>
      </div>

      {{-- Referral code --}}
      <div class="col-12 col-md-4">
        <label for="referral_tracking_code" class="form-label small text-muted mb-1">کد رهگیری نسخه / ارجاع (اختیاری)</label>
        <input type="text"
               id="referral_tracking_code"
               name="referral_tracking_code"
               value="{{ old('referral_tracking_code') }}"
               class="form-control @error('referral_tracking_code') is-invalid @enderror"
               dir="ltr"
               maxlength="64"
               placeholder="مثلاً RX-774291">
        @error('referral_tracking_code')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Referring doctor --}}
      <div class="col-12 col-md-4">
        <label for="referring_doctor_name" class="form-label small text-muted mb-1">نام پزشک ارجاع‌دهنده (اختیاری)</label>
        <input type="text"
               id="referring_doctor_name"
               name="referring_doctor_name"
               value="{{ old('referring_doctor_name') }}"
               class="form-control @error('referring_doctor_name') is-invalid @enderror"
               maxlength="190"
               placeholder="مثلاً دکتر امیر حسینی">
        @error('referring_doctor_name')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Patient note --}}
      <div class="col-12 col-md-6">
        <label for="patient_note" class="form-label small text-muted mb-1">یادداشت بیمار (اختیاری)</label>
        <textarea id="patient_note"
                  name="patient_note"
                  rows="2"
                  class="form-control @error('patient_note') is-invalid @enderror"
                  maxlength="1000"
                  placeholder="توضیحی که بیمار یا پذیرش عنوان کرده است">{{ old('patient_note') }}</textarea>
        @error('patient_note')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      {{-- Staff note --}}
      <div class="col-12 col-md-6">
        <label for="staff_note" class="form-label small text-muted mb-1">یادداشت داخلی پرسنل (اختیاری)</label>
        <textarea id="staff_note"
                  name="staff_note"
                  rows="2"
                  class="form-control @error('staff_note') is-invalid @enderror"
                  maxlength="1000"
                  placeholder="فقط برای پرسنل کلینیک نمایش داده می‌شود">{{ old('staff_note') }}</textarea>
        @error('staff_note')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button type="submit" class="btn btn-taban-primary" id="adminAppointmentSubmitBtn">ثبت نوبت</button>
      <a href="{{ route('admin.appointments.index') }}" class="btn btn-taban-soft">انصراف</a>
    </div>
  </form>
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
  <script>
    (function () {
      var form = document.getElementById('adminAppointmentForm');
      if (!form) return;

      var submitting = false;
      var submitButtons = form.querySelectorAll('button[type="submit"]');

      function resetButtons() {
        submitting = false;
        for (var i = 0; i < submitButtons.length; i++) {
          submitButtons[i].disabled = false;
          if (submitButtons[i].getAttribute('data-original-text')) {
            submitButtons[i].textContent = submitButtons[i].getAttribute('data-original-text');
          }
        }
      }

      // Prevent rapid double-click / double-submit creating two appointments.
      form.addEventListener('submit', function (e) {
        if (submitting) {
          e.preventDefault();
          return;
        }

        submitting = true;

        for (var i = 0; i < submitButtons.length; i++) {
          if (! submitButtons[i].getAttribute('data-original-text')) {
            submitButtons[i].setAttribute('data-original-text', submitButtons[i].textContent);
          }
          submitButtons[i].disabled = true;
          submitButtons[i].textContent = 'در حال ثبت…';
        }
      });

      // If the user comes back with the browser Back button (bfcache), re-enable.
      window.addEventListener('pageshow', function (e) {
        if (e.persisted) resetButtons();
      });
    })();
  </script>
@endpush
