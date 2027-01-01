@extends('patient.layouts.master')

@section('title', 'اطلاعات من و بیمه‌ها')
@section('page_title', 'اطلاعات من و بیمه‌ها')
@section('page_subtitle', 'ویرایش مشخصات، مدیریت بیمه‌های ذخیره‌شده و تنظیم اعلان‌ها')

@php
  // ---------------------------------------------------------------------
  // Placeholder data — replace with:
  //   $patient, $insurances, $insuranceCompanies, $notificationPreferences
  // ---------------------------------------------------------------------
  $patientUser = $patient ?? auth('patient')->user() ?? (object) [
    'first_name' => 'مریم',
    'last_name' => 'رضایی',
    'national_code' => '0079••••42',
    'is_foreign' => false,
    'passport_number' => null,
    'phone' => '0912•••4321',
    'email' => 'maryam.rz@example.com',
    'birth_date_label' => '۱۳۸۰/۰۷/۰۷',
    'gender' => 'female',
    'landline' => '۰۱۱۳۳۴۴۵۵۶۶',
    'province' => 'مازندران',
    'city' => 'ساری',
    'address' => 'ساری، خیابان نمونه، کوچه ۱۲، پلاک ۸',
    'patient_code' => 'TB-10427',
    'phone_verified' => true,
  ];

  $genderOptions = [
    'female' => 'زن',
    'male' => 'مرد',
    'other' => 'سایر',
    'unknown' => 'نامشخص',
  ];

  $insurances = $insurances ?? [
    (object) [
      'id' => 11,
      'company_name' => 'سازمان تأمین اجتماعی',
      'policy_number' => '۱۱-۲۳۴۵۶۷۸۹',
      'insured_person_name' => 'مریم رضایی',
      'valid_until_label' => 'بدون محدودیت زمانی',
      'is_primary' => true,
    ],
    (object) [
      'id' => 12,
      'company_name' => 'بیمه تکمیلی دانا',
      'policy_number' => 'DN-۸۸۲۹۱۷',
      'insured_person_name' => 'مریم رضایی',
      'valid_until_label' => '۱۴۰۵/۰۶/۳۱',
      'is_primary' => false,
    ],
  ];

  $insuranceCompanies = $insuranceCompanies ?? [
    (object) ['id' => 1, 'name' => 'سازمان تأمین اجتماعی'],
    (object) ['id' => 2, 'name' => 'بیمه خدمات درمانی (سلامت)'],
    (object) ['id' => 3, 'name' => 'بیمه تکمیلی دانا'],
    (object) ['id' => 4, 'name' => 'بیمه تکمیلی ایران'],
    (object) ['id' => 5, 'name' => 'بیمه آسیا'],
  ];

  $notificationPreferences = $notificationPreferences ?? [
    'sms_appointment_reminder' => true,
    'sms_result_ready' => true,
    'sms_status_change' => true,
    'call_required_service' => true,
    'sms_offers' => false,
    'email_receipt' => false,
  ];

  $prefRows = [
    ['key' => 'sms_appointment_reminder', 'title' => 'پیامک یادآوری نوبت', 'sub' => '۲۴ ساعت قبل از نوبت یادآوری پیامکی ارسال می‌شود.'],
    ['key' => 'sms_result_ready', 'title' => 'پیامک آماده‌شدن جواب', 'sub' => 'به محض انتشار گزارش تصویربرداری توسط پزشک، به شما اطلاع می‌دهیم.'],
    ['key' => 'sms_status_change', 'title' => 'پیامک تأیید یا تغییر نوبت', 'sub' => 'اطلاع‌رسانی تأیید نوبت، تماس انجام‌شده و یادآوری پرداخت.'],
    ['key' => 'call_required_service', 'title' => 'تماس پذیرش برای خدمات نیازمند هماهنگی', 'sub' => 'برای خدماتی که نیاز به تأیید تلفنی دارند، پذیرش با شما تماس می‌گیرد.'],
    ['key' => 'sms_offers', 'title' => 'پیامک تخفیف‌ها و کمپین‌ها', 'sub' => 'اخبار تخفیف رزرو آنلاین و خدمات جدید تابان (اختیاری).'],
    ['key' => 'email_receipt', 'title' => 'ارسال فاکتور به ایمیل', 'sub' => 'رسید پرداخت و فاکتور نوبت به ایمیل شما ارسال می‌شود.'],
  ];
@endphp

@section('content')
  {{-- Profile hero --}}
  <div class="p-card mb-3">
    <div class="profile-hero">
      <span class="profile-avatar-lg" aria-hidden="true">{{ mb_substr(($patientUser->first_name ?? 'م'), 0, 1) }}</span>
      <div style="flex: 1; min-width: 0;">
        <div class="profile-name">{{ $patientUser->first_name ?? '' }} {{ $patientUser->last_name ?? '' }}</div>
        <div class="profile-sub">
          کد پرونده: <span class="code-chip" dir="ltr">{{ $patientUser->patient_code ?? '—' }}</span>
          <span class="ms-1" dir="ltr">{{ $patientUser->phone ?? '' }}</span>
        </div>
        <div class="mt-2 d-flex flex-wrap gap-2">
          @if($patientUser->phone_verified ?? false)
            <span class="verified-dot">✓ شماره موبایل تأیید شده</span>
          @else
            <span class="status-pill status-warn">شماره موبایل تأیید نشده</span>
          @endif
          <span class="status-pill status-neutral">ورود با رمز یک‌بارمصرف (OTP)</span>
        </div>
      </div>
    </div>
  </div>

  <div class="profile-grid">
    {{-- ===================== Personal information ===================== --}}
    <section class="p-card" aria-labelledby="profileInfoTitle">
      <div class="p-card-header">
        <h2 class="p-card-title" id="profileInfoTitle">👤 اطلاعات فردی</h2>
      </div>

      <form method="POST"
            action="{{ Route::has('patient.profile.update') ? route('patient.profile.update') : '#' }}"
            id="profileInfoForm">
        @csrf
        @method('PUT')

        <div class="info-grid">
          <div class="field">
            <label class="form-label" for="firstName">نام</label>
            <input type="text" class="form-control" id="firstName" name="first_name"
                   value="{{ $patientUser->first_name ?? '' }}" required autocomplete="given-name">
          </div>
          <div class="field">
            <label class="form-label" for="lastName">نام خانوادگی</label>
            <input type="text" class="form-control" id="lastName" name="last_name"
                   value="{{ $patientUser->last_name ?? '' }}" required autocomplete="family-name">
          </div>
          <div class="field">
            <label class="form-label" for="nationalCode">کد ملی</label>
            <input type="text" class="form-control" id="nationalCode" name="national_code" dir="ltr"
                   value="{{ $patientUser->national_code ?? '' }}" readonly aria-describedby="nationalCodeHint">
            <p class="form-hint" id="nationalCodeHint">
              @if($patientUser->is_foreign ?? false)
                برای اتباع خارجی، شماره پاسپورت ملاک است؛ برای اصلاح کد ملی با پذیرش تماس بگیرید.
              @else
                برای اصلاح کد ملی با پذیرش تماس بگیرید.
              @endif
            </p>
          </div>
          <div class="field">
            <label class="form-label" for="passportNumber">شماره پاسپورت (اتباع خارجی)</label>
            <input type="text" class="form-control" id="passportNumber" name="passport_number" dir="ltr"
                   value="{{ old('passport_number', $patientUser->passport_number ?? '') }}"
                   maxlength="20" placeholder="A1234567" autocomplete="off" aria-describedby="passportHint">
            <p class="form-hint" id="passportHint">اگر اتباع خارجی هستید، شماره پاسپورت (۶ تا ۲۰ کاراکتر انگلیسی، رقم یا خط تیره) الزامی است.</p>
          </div>
          <div class="field">
            <label class="check-row" for="isForeign">
              <input type="checkbox" id="isForeign" name="is_foreign" value="1" @checked(old('is_foreign', $patientUser->is_foreign ?? false))>
              <span>اتباع خارجی (دارای شماره پاسپورت) — به‌جای کد ملی، شماره پاسپورت ملاک است.</span>
            </label>
          </div>
          <div class="field">
            <label class="form-label" for="phone">شماره موبایل (نام کاربری ورود)</label>
            <input type="text" class="form-control" id="phone" name="phone" dir="ltr"
                   value="{{ $patientUser->phone ?? '' }}" readonly aria-describedby="phoneHint">
            <p class="form-hint" id="phoneHint">شماره موبایل مبنای ورود با رمز یک‌بارمصرف است.</p>
          </div>
          <div class="field">
            <label class="form-label" for="email">ایمیل (اختیاری)</label>
            <input type="email" class="form-control" id="email" name="email" dir="ltr"
                   value="{{ $patientUser->email ?? '' }}" placeholder="name@example.com">
          </div>
          <div class="field">
            <label class="form-label" for="birthDate">تاریخ تولد (شمسی)</label>
            <input type="text" class="form-control" id="birthDate" name="birth_date"
                   value="{{ $patientUser->birth_date_label ?? '' }}"
                   data-jalali-picker
                   autocomplete="off"
                   placeholder="۱۳۸۰/۰۷/۰۷">
          </div>
          <div class="field">
            <label class="form-label" for="gender">جنسیت</label>
            <select class="form-select" id="gender" name="gender">
              @foreach($genderOptions as $value => $label)
                <option value="{{ $value }}" @selected(($patientUser->gender ?? 'unknown') === $value)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div class="field">
            <label class="form-label" for="landline">تلفن ثابت (اختیاری)</label>
            <input type="text" class="form-control" id="landline" name="landline" dir="ltr"
                   value="{{ $patientUser->landline ?? '' }}">
          </div>
          <div class="field">
            <label class="form-label" for="province">استان</label>
            <input type="text" class="form-control" id="province" name="province" value="{{ $patientUser->province ?? '' }}">
          </div>
          <div class="field">
            <label class="form-label" for="city">شهر</label>
            <input type="text" class="form-control" id="city" name="city" value="{{ $patientUser->city ?? '' }}">
          </div>
        </div>

        <div class="field">
          <label class="form-label" for="address">نشانی</label>
          <textarea class="form-control" id="address" name="address" rows="2">{{ $patientUser->address ?? '' }}</textarea>
        </div>

        <button type="submit" class="btn-p btn-p-primary">ذخیره اطلاعات</button>
      </form>
    </section>

    {{-- ===================== Notification preferences ===================== --}}
    <section class="p-card" aria-labelledby="notifTitle">
      <div class="p-card-header">
        <h2 class="p-card-title" id="notifTitle">🔔 تنظیمات اعلان‌ها</h2>
      </div>

      <form method="POST"
            action="{{ Route::has('patient.profile.update') ? route('patient.profile.update') : '#' }}"
            id="notificationPrefsForm">
        @csrf
        @method('PUT')
        <input type="hidden" name="section" value="notifications">

        @foreach($prefRows as $row)
          <div class="switch-row">
            <div class="switch-copy">
              <label class="switch-title" for="pref_{{ $row['key'] }}">{{ $row['title'] }}</label>
              <div class="switch-sub">{{ $row['sub'] }}</div>
            </div>
            <label class="switch" aria-label="{{ $row['title'] }}">
              <input type="checkbox"
                     id="pref_{{ $row['key'] }}"
                     name="notifications[{{ $row['key'] }}]"
                     value="1"
                     @checked($notificationPreferences[$row['key']] ?? false)>
              <span class="switch-track" aria-hidden="true"></span>
            </label>
          </div>
        @endforeach

        <div class="form-hint mb-3">
          تبلیغات و تخفیف‌ها فقط با رضایت شما ارسال می‌شود و هر زمان می‌توانید این تنظیمات را تغییر دهید.
        </div>

        <button type="submit" class="btn-p btn-p-primary">ذخیره تنظیمات اعلان</button>
      </form>
    </section>

    {{-- ===================== Saved insurances ===================== --}}
    <section class="p-card section-anchor" id="insurances" aria-labelledby="insurancesTitle">
      <div class="p-card-header">
        <h2 class="p-card-title" id="insurancesTitle">🛡️ بیمه‌های ذخیره‌شده</h2>
        <span class="discount-chip">{{ count($insurances) }} بیمه</span>
      </div>

      <div class="grid grid-2 mb-3">
        @forelse($insurances as $insurance)
          <div class="insurance-card {{ $insurance->is_primary ?? false ? 'is-primary' : '' }}">
            <div class="insurance-top">
              <div class="insurance-name">{{ $insurance->company_name }}</div>
              @if($insurance->is_primary ?? false)
                <span class="status-pill status-accent">پیش‌فرض</span>
              @endif
            </div>
            <div class="insurance-meta">
              <div>شماره بیمه‌نامه: <span dir="ltr">{{ $insurance->policy_number ?? '—' }}</span></div>
              <div>نام بیمه‌شده: {{ $insurance->insured_person_name ?? '—' }}</div>
              <div>اعتبار تا: {{ $insurance->valid_until_label ?? '—' }}</div>
            </div>
            <div class="btn-row mt-2">
              <form method="POST"
                    action="{{ Route::has('patient.insurances.destroy') ? route('patient.insurances.destroy', $insurance->id) : '#' }}"
                    data-confirm="آیا از حذف این بیمه مطمئن هستید؟">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-p btn-p-sm btn-p-danger">حذف</button>
              </form>
            </div>
          </div>
        @empty
          <div class="empty-state" style="grid-column: 1 / -1;">
            <div class="empty-state-icon" aria-hidden="true">🛡️</div>
            هنوز بیمه‌ای ثبت نکرده‌اید. با افزودن بیمه، سهم بیمه در نوبت‌های بعدی سریع‌تر محاسبه می‌شود.
          </div>
        @endforelse
      </div>

      <details class="record-more">
        <summary>افزودن بیمه جدید</summary>
        <form method="POST"
              action="{{ Route::has('patient.insurances.store') ? route('patient.insurances.store') : '#' }}"
              enctype="multipart/form-data"
              class="mt-3"
              id="addInsuranceForm">
          @csrf
          <div class="info-grid">
            <div class="field">
              <label class="form-label" for="insuranceCompanyId">شرکت بیمه</label>
              <select class="form-select" id="insuranceCompanyId" name="insurance_company_id" required>
                <option value="">انتخاب کنید…</option>
                @foreach($insuranceCompanies as $company)
                  <option value="{{ $company->id }}">{{ $company->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="field">
              <label class="form-label" for="policyNumber">شماره بیمه‌نامه</label>
              <input type="text" class="form-control" id="policyNumber" name="policy_number" required>
            </div>
            <div class="field">
              <label class="form-label" for="insuredPersonName">نام بیمه‌شده</label>
              <input type="text" class="form-control" id="insuredPersonName" name="insured_person_name"
                     value="{{ $patientUser->first_name ?? '' }} {{ $patientUser->last_name ?? '' }}">
            </div>
            <div class="field">
              <label class="form-label" for="validUntil">اعتبار تا (اختیاری)</label>
              <input type="text" class="form-control" id="validUntil" name="valid_until" placeholder="۱۴۰۵/۰۶/۳۱">
            </div>
          </div>

          <div class="field">
            <label class="form-label" for="insuranceDoc">تصویر کارت بیمه (اختیاری)</label>
            <label class="file-drop" for="insuranceDoc">
              <span class="file-drop-icon" aria-hidden="true">🪪</span>
              <span style="flex: 1; min-width: 0;">
                <input type="file" id="insuranceDoc" name="document" accept=".pdf,.jpg,.jpeg,.png">
                <span class="form-hint" style="display:block;">فایل روی فضای خصوصی ذخیره می‌شود و فقط پرسنل مجاز کلینیک به آن دسترسی دارند.</span>
              </span>
            </label>
          </div>

          <div class="field">
            <label class="check-row" for="isPrimary">
              <input type="checkbox" id="isPrimary" name="is_primary" value="1">
              <span>این بیمه، بیمه اصلی من برای نوبت‌های آینده باشد.</span>
            </label>
          </div>

          <button type="submit" class="btn-p btn-p-primary">افزودن بیمه</button>
        </form>
      </details>
    </section>

    {{-- ===================== Security ===================== --}}
    <section class="p-card" aria-labelledby="securityTitle">
      <div class="p-card-header">
        <h2 class="p-card-title" id="securityTitle">🔐 امنیت حساب</h2>
      </div>
      <p class="small text-muted mb-3" style="line-height: 1.8;">
        ورود به پنل فقط با شماره موبایل تأییدشده و <strong>رمز یک‌بارمصرف (OTP)</strong> انجام می‌شود؛ رمز ثابت ذخیره نمی‌شود.
        اگر گوشی شما در اختیار فرد دیگری قرار گرفته یا می‌خواهید از دستگاه‌های دیگر خارج شوید، از گزینه زیر استفاده کنید.
      </p>
      <div class="callout callout-info mb-3">
        <span class="callout-icon" aria-hidden="true">📱</span>
        <div>
          آخرین ورود: <strong>امروز، ۲۳:۴۵</strong> · دستگاه فعلی: <strong>گوشی اندروید</strong>
        </div>
      </div>
      @if(Route::has('patient.sessions.destroy'))
        <form method="POST" action="{{ route('patient.sessions.destroy') }}" data-confirm="از همه دستگاه‌های دیگر خارج می‌شوید. ادامه می‌دهید؟">
          @csrf
          @method('DELETE')
          <button type="submit" class="btn-p btn-p-soft">خروج از همه دستگاه‌های دیگر</button>
        </form>
      @else
        <button type="button" class="btn-p btn-p-soft" disabled title="پس از تعریف مسیر patient.sessions.destroy فعال می‌شود">
          خروج از همه دستگاه‌های دیگر
        </button>
      @endif
    </section>
  </div>
@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
