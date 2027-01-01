@extends('admin.layouts.master')

@section('title', 'جزئیات نوبت ' . $appointment->booking_code)
@section('page_title', 'جزئیات نوبت')
@section('page_subtitle', 'کد نوبت: ' . $appointment->booking_code)

@section('page_actions')
  <a href="{{ route('admin.appointments.slip', $appointment) }}" target="_blank" rel="noopener" class="btn btn-taban-soft">چاپ برگه نوبت</a>
  <a href="{{ route('admin.appointments.index') }}" class="btn btn-taban-soft">بازگشت به صف نوبت‌ها</a>
@endsection

@section('content')
  @php
    $patient = $appointment->patient;
    $service = $appointment->service;
    $device = $appointment->device;
    $branch = $appointment->clinic_branch;
    $doctor = $appointment->doctor_profile;
    $doctorName = $doctor?->staff_user?->name;

    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('appointments.manage');
    $canCancel = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('appointments.cancel');

    $currentStatus = $appointment->status;
    $currentStatusValue = $currentStatus instanceof \BackedEnum ? $currentStatus->value : (string) $currentStatus;
    $isAwaitingCall = $currentStatusValue === 'awaiting_call';
    $isCancelled = $currentStatusValue === 'cancelled';
    $isCompleted = $currentStatusValue === 'completed';
    $canConfirmCall = ! $appointment->phone_call_completed
      && ! in_array($currentStatusValue, ['cancelled', 'completed', 'no_show'], true);

    $sourceLabels = [
      'website' => 'وب‌سایت',
      'staff' => 'پذیرش (ثبت دستی)',
      'phone' => 'تماس تلفنی',
      'api' => 'سرویس بیرونی',
    ];
    $priorityLabels = [
      'normal' => 'عادی',
      'urgent' => 'فوری',
      'emergency' => 'اورژانسی',
    ];
    $genderLabels = [
      'female' => 'زن',
      'male' => 'مرد',
      'other' => 'سایر',
      'unknown' => 'نامشخص',
    ];

    $sourceLabel = $sourceLabels[$appointment->booking_source] ?? (string) $appointment->booking_source;
    $priorityLabel = $priorityLabels[$appointment->priority] ?? (string) $appointment->priority;
    $genderLabel = $patient ? ($genderLabels[$patient->gender] ?? (string) $patient->gender) : '—';

    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $formatMoney = function ($amount, ?string $currency = null): string {
      $amount = (float) ($amount ?? 0);
      $currency = strtoupper((string) ($currency ?? 'IRR'));

      if ($currency === 'IRR') {
        return number_format($amount / 10) . ' تومان';
      }

      return number_format($amount) . ' ' . $currency;
    };
  @endphp

  <div class="row g-3">
    <div class="col-12 col-xl-8">

      {{-- Patient card --}}
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">اطلاعات بیمار</h2>
          @if($patient && method_exists($patient, 'trashed') && $patient->trashed())
            <span class="status-pill status-neutral">پرونده بایگانی‌شده</span>
          @endif
        </div>

        @if($patient)
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <div class="text-muted small mb-1">نام و نام خانوادگی</div>
              <div class="fw-bold">{{ $patient->first_name }} {{ $patient->last_name }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">موبایل</div>
              <div>{{ $patient->phone ?: '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">کد ملی</div>
              <div>{{ $patient->national_code ?: '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">شماره پرونده</div>
              <div>{{ $patient->patient_code ?: '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">جنسیت</div>
              <div>{{ $genderLabel }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">تاریخ تولد</div>
              <div>{{ $formatDate($patient->birth_date, 'Y/m/d') }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">ایمیل</div>
              <div>{{ $patient->email ?: '—' }}</div>
            </div>
            @if($patient->province || $patient->city)
              <div class="col-12 col-md-6">
                <div class="text-muted small mb-1">شهر / استان</div>
                <div>{{ trim(($patient->city ?? '') . ' ' . ($patient->province ?? '')) ?: '—' }}</div>
              </div>
            @endif
          </div>
        @else
          <div class="text-muted small py-2">اطلاعات بیمار در دسترس نیست.</div>
        @endif
      </div>

      {{-- Appointment details card --}}
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">جزئیات نوبت</h2>
          <div class="d-flex align-items-center gap-1 flex-wrap">
            @if($appointment->is_emergency_slot ?? false)
              <span class="status-pill status-danger">🚨 اورژانسی</span>
            @endif
            <x-admin.status-badge :status="$appointment->status" type="appointment" />
          </div>
        </div>

        <div class="row g-3">
          <div class="col-6 col-md-4">
            <div class="text-muted small mb-1">کد نوبت</div>
            <div class="fw-bold">{{ $appointment->booking_code }}</div>
          </div>
          <div class="col-6 col-md-4">
            <div class="text-muted small mb-1">منبع رزرو</div>
            <div>{{ $sourceLabel }}</div>
          </div>
          <div class="col-6 col-md-4">
            <div class="text-muted small mb-1">اولویت</div>
            <div>
              @if($appointment->is_emergency_slot ?? false)
                <span class="status-pill status-danger">اورژانسی (پذیرش)</span>
              @else
                {{ $priorityLabel }}
              @endif
            </div>
          </div>
          <div class="col-6 col-md-4">
            <div class="text-muted small mb-1">شروع نوبت</div>
            <div>{{ $formatDate($appointment->starts_at) }}</div>
          </div>
          <div class="col-6 col-md-4">
            <div class="text-muted small mb-1">پایان نوبت</div>
            <div>{{ $formatDate($appointment->ends_at) }}</div>
          </div>
          <div class="col-12 col-md-4">
            <div class="text-muted small mb-1">شعبه</div>
            <div>{{ $branch?->name ?? '—' }}</div>
          </div>
          <div class="col-12 col-md-6">
            <div class="text-muted small mb-1">خدمت</div>
            <div>{{ $service?->name ?? '—' }}</div>
            @if($service?->service_category)
              <small class="text-muted">{{ $service->service_category->name }}</small>
            @endif
          </div>
          <div class="col-12 col-md-6">
            <div class="text-muted small mb-1">دستگاه تصویربرداری</div>
            <div>{{ $device?->name ?? 'بدون دستگاه' }}</div>
          </div>
          <div class="col-12 col-md-6">
            <div class="text-muted small mb-1">پزشک</div>
            <div>{{ $doctorName ?: '—' }}</div>
            @if($doctor?->specialty)
              <small class="text-muted">{{ $doctor->specialty }}</small>
            @endif
          </div>
          <div class="col-6 col-md-3">
            <div class="text-muted small mb-1">مبلغ خدمت</div>
            <div>{{ $formatMoney($appointment->service_price_snapshot, $appointment->currency) }}</div>
          </div>
          <div class="col-6 col-md-3">
            <div class="text-muted small mb-1">مبلغ نهایی</div>
            <div class="fw-bold">{{ $formatMoney($appointment->final_price_snapshot, $appointment->currency) }}</div>
          </div>
          <div class="col-6 col-md-3">
            <div class="text-muted small mb-1">بیعانه</div>
            <div>{{ $formatMoney($appointment->deposit_snapshot, $appointment->currency) }}</div>
          </div>
          @if((float) $appointment->discount_amount > 0)
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">تخفیف</div>
              <div>{{ $formatMoney($appointment->discount_amount, $appointment->currency) }}</div>
            </div>
          @endif
          @if((float) $appointment->insurance_share_amount > 0)
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">سهم بیمه</div>
              <div>{{ $formatMoney($appointment->insurance_share_amount, $appointment->currency) }}</div>
            </div>
          @endif
          @if($appointment->referral_tracking_code)
            <div class="col-6 col-md-4">
              <div class="text-muted small mb-1">کد رهگیری ارجاع</div>
              <div>{{ $appointment->referral_tracking_code }}</div>
            </div>
          @endif
          @if($appointment->referring_doctor_name)
            <div class="col-6 col-md-4">
              <div class="text-muted small mb-1">پزشک ارجاع‌کننده</div>
              <div>{{ $appointment->referring_doctor_name }}</div>
            </div>
          @endif
          <div class="col-6 col-md-4">
            <div class="text-muted small mb-1">تماس پذیرش</div>
            @if($appointment->phone_call_completed)
              <span class="status-pill status-ok">تماس انجام شد</span>
              @if($appointment->phone_call_completed_at)
                <small class="text-muted d-block mt-1">{{ $formatDate($appointment->phone_call_completed_at) }}</small>
              @endif
            @else
              <span class="status-pill status-warn">تماس لازم است</span>
            @endif
          </div>
          @if($appointment->patient_note)
            <div class="col-12">
              <div class="text-muted small mb-1">توضیح بیمار</div>
              <div>{{ $appointment->patient_note }}</div>
            </div>
          @endif
          @if($appointment->staff_note)
            <div class="col-12">
              <div class="text-muted small mb-1">یادداشت پرسنل</div>
              <div>{{ $appointment->staff_note }}</div>
            </div>
          @endif
        </div>

        <div class="border-top mt-3 pt-3">
          <div class="row g-3">
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">تأیید نوبت</div>
              <div>{{ $formatDate($appointment->confirmed_at) }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">پذیرش حضوری</div>
              <div>{{ $formatDate($appointment->checked_in_at) }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">تکمیل تصویربرداری</div>
              <div>{{ $formatDate($appointment->completed_at) }}</div>
            </div>
            <div class="col-6 col-md-3">
              <div class="text-muted small mb-1">زمان لغو</div>
              <div>{{ $formatDate($appointment->cancelled_at) }}</div>
            </div>
            @if($isCancelled)
              <div class="col-12">
                <div class="alert alert-danger rounded-4 border-0 mb-0 py-2 px-3">
                  <div class="fw-bold small mb-1">این نوبت لغو شده است.</div>
                  @if($appointment->cancellation_reason)
                    <div class="small">دلیل لغو: {{ $appointment->cancellation_reason }}</div>
                  @endif
                  @if($appointment->staff_user)
                    <div class="small">لغوکننده: {{ $appointment->staff_user->name }}</div>
                  @endif
                </div>
              </div>
            @endif
          </div>
        </div>
      </div>

      {{-- Status history --}}
      <div class="surface-card">
        <div class="surface-card-header">
          <h2 class="surface-card-title">تاریخچه وضعیت</h2>
        </div>

        @forelse($appointment->appointment_status_histories as $history)
          @php
            $fromValue = $history->old_status instanceof \BackedEnum ? $history->old_status->value : $history->old_status;
            $toValue = $history->new_status instanceof \BackedEnum ? $history->new_status->value : $history->new_status;
            $fromLabel = $fromValue ? ($statusLabels[$fromValue] ?? $fromValue) : '—';
            $toLabel = $statusLabels[$toValue] ?? ($toValue ?: '—');
          @endphp
          <div class="d-flex align-items-start justify-content-between gap-3 py-2 border-bottom">
            <div>
              <div class="small fw-semibold">{{ $fromLabel }} ← {{ $toLabel }}</div>
              @if($history->note)
                <div class="text-muted small">{{ $history->note }}</div>
              @endif
              @if($history->staff_user)
                <div class="text-muted" style="font-size: 11.5px;">تغییر توسط: {{ $history->staff_user->name }}</div>
              @endif
            </div>
            <div class="text-muted small text-nowrap">{{ $formatDate($history->created_at) }}</div>
          </div>
        @empty
          <div class="text-muted small py-2">هنوز تغییری در وضعیت این نوبت ثبت نشده است.</div>
        @endforelse
      </div>
    </div>

    <div class="col-12 col-xl-4">

      {{-- Reschedule appointment (collapsible) --}}
      @if($canManage && ! $isCancelled && ! $isCompleted && $currentStatusValue !== 'no_show')
        @php
          $rescheduleHasErrors = $errors->hasAny(['booking_date', 'booking_date_jalali', 'start_time', 'device_id', 'doctor_profile_id', 'reason']);
          $currentDateJalali = \App\Support\JalaliDate::toJalaliString($appointment->starts_at, 'Y/m/d');
          $rescheduleDateGregorian = old('booking_date', $appointment->starts_at?->format('Y-m-d'));
          $rescheduleDateJalali = $rescheduleDateGregorian
            ? \App\Support\JalaliDate::toJalaliString($rescheduleDateGregorian, 'Y/m/d')
            : $currentDateJalali;
          $rescheduleTime = old('start_time', $appointment->starts_at?->format('H:i'));
        @endphp
        <details class="surface-card mb-3" @if($rescheduleHasErrors) open @endif>
          <summary class="surface-card-header" style="cursor:pointer;">
            <h2 class="surface-card-title mb-0">جابه‌جایی زمان نوبت</h2>
            <span class="status-pill status-neutral">پیشنهاد تغییر زمان</span>
          </summary>
          <div class="pt-2">
            <form method="POST" action="{{ route('admin.appointments.reschedule', $appointment) }}">
              @csrf
              @method('PATCH')

              <label class="form-label small text-muted mb-1" for="reschedule_date_jalali">تاریخ جدید — شمسی (الزامی)</label>
              <input type="text"
                     id="reschedule_date_jalali"
                     value="{{ $rescheduleDateJalali }}"
                     class="form-control mb-1 @error('booking_date') is-invalid @enderror @error('booking_date_jalali') is-invalid @enderror"
                     data-jalali-picker
                     data-target="#reschedule_booking_date"
                     data-min-today="true"
                     autocomplete="off"
                     placeholder="۱۴۰۵/۱۰/۱۱">
              <input type="hidden" id="reschedule_booking_date" name="booking_date" value="{{ $rescheduleDateGregorian }}">
              @error('booking_date')
                <div class="text-danger small mb-2">{{ $message }}</div>
              @enderror
              @error('booking_date_jalali')
                <div class="text-danger small mb-2">{{ $message }}</div>
              @enderror

              <label class="form-label small text-muted mb-1" for="reschedule_start_time">ساعت شروع جدید (الزامی)</label>
              <input type="time"
                     id="reschedule_start_time"
                     name="start_time"
                     value="{{ $rescheduleTime }}"
                     class="form-control mb-2 @error('start_time') is-invalid @enderror"
                     required>
              @error('start_time')
                <div class="text-danger small mb-2">{{ $message }}</div>
              @enderror

              <label class="form-label small text-muted mb-1" for="reschedule_device_id">دستگاه (اختیاری)</label>
              <select id="reschedule_device_id" name="device_id" class="form-select mb-2 @error('device_id') is-invalid @enderror">
                <option value="">بدون تغییر (فعلی: {{ $device?->name ?? 'بدون دستگاه' }})</option>
                @foreach($rescheduleDevices ?? [] as $rescheduleDevice)
                  <option value="{{ $rescheduleDevice->id }}" @selected((string) old('device_id') === (string) $rescheduleDevice->id)>
                    {{ $rescheduleDevice->name }} ({{ $rescheduleDevice->type }})
                  </option>
                @endforeach
              </select>
              @error('device_id')
                <div class="text-danger small mb-2">{{ $message }}</div>
              @enderror

              <label class="form-label small text-muted mb-1" for="reschedule_doctor_profile_id">پزشک (اختیاری)</label>
              <select id="reschedule_doctor_profile_id" name="doctor_profile_id" class="form-select mb-2 @error('doctor_profile_id') is-invalid @enderror">
                <option value="">بدون تغییر (فعلی: {{ $doctorName ?: 'بدون پزشک' }})</option>
                @foreach($rescheduleDoctors ?? [] as $rescheduleDoctor)
                  <option value="{{ $rescheduleDoctor->id }}" @selected((string) old('doctor_profile_id') === (string) $rescheduleDoctor->id)>
                    {{ $rescheduleDoctor->staff_user->name ?? ('پزشک #' . $rescheduleDoctor->id) }}@if($rescheduleDoctor->specialty) — {{ $rescheduleDoctor->specialty }} @endif
                  </option>
                @endforeach
              </select>
              @error('doctor_profile_id')
                <div class="text-danger small mb-2">{{ $message }}</div>
              @enderror

              <label class="form-label small text-muted mb-1" for="reschedule_reason">دلیل جابه‌جایی (اختیاری)</label>
              <textarea id="reschedule_reason"
                        name="reason"
                        rows="2"
                        maxlength="500"
                        class="form-control mb-2 @error('reason') is-invalid @enderror"
                        placeholder="مثلاً: درخواست بیمار برای ساعت دیرتر">{{ old('reason') }}</textarea>
              @error('reason')
                <div class="text-danger small mb-2">{{ $message }}</div>
              @enderror

              <button type="submit" class="btn btn-taban-primary w-100">جابه‌جایی نوبت</button>
              <div class="text-muted mt-2" style="font-size: 11.5px;">
                مدت خدمت حفظ می‌شود و تداخل دستگاه، پزشک، خدمت و نوبت‌های همان بیمار سمت سرور بررسی می‌شود.
              </div>
            </form>
          </div>
        </details>
      @endif

      {{-- Confirm admission phone call --}}
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">تماس پذیرش</h2>
          @if($appointment->phone_call_completed)
            <span class="status-pill status-ok">انجام شد</span>
          @else
            <span class="status-pill status-warn">در انتظار</span>
          @endif
        </div>

        @if($canConfirmCall && $canManage)
          <form method="POST" action="{{ route('admin.appointments.confirm-call', $appointment) }}">
            @csrf
            @method('PATCH')

            <label class="form-label small text-muted mb-1" for="confirm-call-note">یادداشت تماس (اختیاری)</label>
            <input type="text"
                   id="confirm-call-note"
                   name="note"
                   maxlength="500"
                   class="form-control mb-3"
                   placeholder="مثلاً: بیمار تماس گرفت و راهنمایی شد">

            <button type="submit" class="btn btn-taban-primary w-100">
              @if($isAwaitingCall)
                ثبت تماس پذیرش و تأیید نوبت
              @else
                ثبت انجام تماس پذیرش
              @endif
            </button>
            <div class="text-muted mt-2" style="font-size: 11.5px;">
              @if($isAwaitingCall)
                با ثبت این فرم، وضعیت نوبت از «در انتظار تماس پذیرش» به «تأیید شده» تغییر می‌کند.
              @else
                وضعیت نوبت تغییر نمی‌کند و فقط انجام تماس ثبت می‌شود.
              @endif
            </div>
          </form>
        @elseif($appointment->phone_call_completed)
          <div class="text-muted small">
            این تماس قبلاً ثبت شده است.
            @if($appointment->phone_call_completed_at)
              <div>زمان ثبت: {{ $formatDate($appointment->phone_call_completed_at) }}</div>
            @endif
          </div>
        @else
          <div class="text-muted small">برای این وضعیت امکان ثبت تماس پذیرش وجود ندارد.</div>
        @endif
      </div>

      {{-- Change status --}}
      @if($canManage)
        <div class="surface-card mb-3">
          <div class="surface-card-header">
            <h2 class="surface-card-title">تغییر وضعیت نوبت</h2>
          </div>

          <form method="POST" action="{{ route('admin.appointments.status', $appointment) }}">
            @csrf
            @method('PATCH')

            <label class="form-label small text-muted mb-1" for="status">وضعیت جدید</label>
            <select id="status" name="status" class="form-select mb-2" required>
              @foreach($statusLabels as $value => $label)
                <option value="{{ $value }}" @selected($currentStatusValue === $value)>{{ $label }}</option>
              @endforeach
            </select>
            @error('status')
              <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror

            <label class="form-label small text-muted mb-1" for="status-note">یادداشت (اختیاری)</label>
            <textarea id="status-note" name="note" rows="2" maxlength="500" class="form-control mb-3" placeholder="دلیل تغییر وضعیت..."></textarea>
            @error('note')
              <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror

            <button type="submit" class="btn btn-taban-primary w-100">ذخیره وضعیت جدید</button>
          </form>
        </div>
      @endif

      {{-- Cancel appointment --}}
      @if($canCancel && ! $isCancelled && ! $isCompleted)
        <div class="surface-card mb-3">
          <div class="surface-card-header">
            <h2 class="surface-card-title">لغو نوبت</h2>
          </div>

          <form method="POST" action="{{ route('admin.appointments.cancel', $appointment) }}">
            @csrf
            @method('PATCH')

            <label class="form-label small text-muted mb-1" for="cancellation_reason">دلیل لغو (الزامی)</label>
            <textarea id="cancellation_reason"
                      name="cancellation_reason"
                      rows="2"
                      maxlength="255"
                      class="form-control mb-2"
                      placeholder="مثلاً: درخواست خود بیمار"
                      required></textarea>
            @error('cancellation_reason')
              <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror

            <button type="submit" class="btn btn-outline-danger w-100 rounded-pill">لغو این نوبت</button>
          </form>
        </div>
      @endif

      {{-- Payments --}}
      <div class="surface-card">
        <div class="surface-card-header">
          <h2 class="surface-card-title">پرداخت‌های این نوبت</h2>
        </div>

        @forelse($appointment->payments as $payment)
          @php
            $isRial = strtoupper((string) ($payment->currency ?? 'IRR')) === 'IRR';
            $amountToman = $isRial ? ((float) $payment->amount) / 10 : (float) $payment->amount;
          @endphp
          <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
            <div>
              <div class="fw-semibold small">{{ number_format($amountToman) }} تومان</div>
              <div class="text-muted" style="font-size: 11.5px;">
                {{ $formatDate($payment->paid_at ?? $payment->created_at) }}
                @if($isRial)
                  — {{ number_format((float) $payment->amount) }} ریال
                @endif
              </div>
            </div>
            <x-admin.status-badge :status="$payment->status" type="payment" />
          </div>
        @empty
          <div class="text-muted small py-2">هنوز پرداختی برای این نوبت ثبت نشده است.</div>
        @endforelse
      </div>
    </div>
  </div>
@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
