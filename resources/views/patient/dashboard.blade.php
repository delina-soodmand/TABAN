@extends('patient.layouts.master')

@section('title', 'داشبورد')
@section('page_title', 'داشبورد من')
@section('page_subtitle', 'نوبت بعدی، آمادگی اسکن، جواب‌ها و پرداخت‌های شما در یک نگاه')

@php
  // ---------------------------------------------------------------------
  // Placeholder data (replace with controller variables of the same name).
  // Expected: $patient, $nextAppointment, $awaitingCallAppointment,
  //           $latestRecords, $unreadRecordsCount, $onlineDiscountPercent
  // ---------------------------------------------------------------------
  $patientUser = $patient ?? auth('patient')->user() ?? (object) [
    'first_name' => 'مریم',
    'last_name' => 'رضایی',
    'patient_code' => 'TB-10427',
  ];
  $displayName = trim(($patientUser->first_name ?? '') . ' ' . ($patientUser->last_name ?? '')) ?: 'بیمار گرامی';
  $firstWordName = $patientUser->first_name ?? 'مریم';
  $showDiscount = ($showPrices ?? false) && ! ($depositOnly ?? false);
  $depositOnly = $depositOnly ?? \App\Support\ClinicSettings::isDepositOnly();
  $allowCancellation = $allowCancellation ?? \App\Support\ClinicSettings::allowPatientCancellation();
  $clinicPhone = \App\Support\ClinicSettings::clinicPhonePersian();
  $clinicPhoneTel = \App\Support\ClinicSettings::clinicPhoneTel();
  $discountPercent = $showDiscount ? (int) ($onlineDiscountPercent ?? 20) : 0;

  $nextAppointment = $nextAppointment ?? (object) [
    'id' => 41,
    'booking_code' => 'TB-1405-084',
    'service_name' => 'ام‌آر‌آی زانو راست (MRI Knee – بدون تزریق)',
    'service_note' => 'مدت تقریبی: ۳۰ دقیقه · دستگاه MRI 1.5T',
    'date_label' => 'شنبه ۱۲ دی ۱۴۰۵',
    'time_label' => '۱۴:۳۰ تا ۱۵:۰۰',
    'day_number' => '۱۲',
    'month_label' => 'دی',
    'countdown' => '۳ روز دیگر',
    'branch_name' => 'شعبه مرکزی تابان',
    'doctor_name' => 'دکتر سارا محمدی',
    'status' => 'confirmed',
    'referral_tracking_code' => 'RX-774291',
    'requires_referral' => true,
    'requires_form' => true,
    'prep_items' => [
      'لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید.',
      'کارت ملی و برگه نسخه / ارجاع پزشک را همراه داشته باشید.',
      'لباس بدون فلز (زیپ، دکمه فلزی یا آینه) بپوشید؛ جواهرات و ساعت را در خانه بگذارید.',
      'اگر سابقه جراحی زانو، پروتز یا پیچ فلزی دارید، حتماً به تکنسین اطلاع دهید.',
      'برای این نوبت نیازی به ناشتا بودن نیست؛ داروهای جاری خود را طبق معمول مصرف کنید.',
    ],
    'prep_note' => 'اگر باردار هستید یا امکان بارداری دارید، قبل از ورود به اتاق MRI به پذیرش اطلاع دهید.',
    'can_cancel' => true,
  ];

  $awaitingCallAppointment = $awaitingCallAppointment ?? (object) [
    'id' => 42,
    'booking_code' => 'TB-1405-090',
    'service_name' => 'سی‌تی‌اسکن سینوس‌ها',
    'date_label' => 'یکشنبه ۱۴ دی ۱۴۰۵',
    'time_label' => '۱۰:۰۰',
    'status' => 'awaiting_call',
    'phone_note' => 'پذیرش تابان تا پایان امروز برای تأیید جزئیات و آمادگی این نوبت با شما تماس می‌گیرد.',
  ];

  $latestRecords = $latestRecords ?? [
    // NOTE: 'status' here is a local presentation key ('published' | 'pending'),
    // not an app/Enums case — it is derived from is_visible_to_patient + published_at.
    (object) [
      'title' => 'ام‌آر‌آی زانو راست',
      'recorded_at_label' => '۲۸ آذر ۱۴۰۵',
      'status' => 'published',
      'files_count' => 2,
    ],
    (object) [
      'title' => 'سونوگرافی شکم و لگن',
      'recorded_at_label' => '۱۲ آبان ۱۴۰۵',
      'status' => 'published',
      'files_count' => 1,
    ],
  ];

  $recordsBadge = $unreadRecordsCount ?? 1;
  $nextStatus = $nextAppointment->status instanceof \BackedEnum ? $nextAppointment->status->value : (string) $nextAppointment->status;
@endphp

@section('content')
  {{-- Mobile greeting (desktop shows it in the header) --}}
  <div class="mobile-hello d-lg-none">
    <div>
      <div class="mobile-hello-title">سلام، {{ $firstWordName }} جان 👋</div>
      <div class="mobile-hello-sub">کد پرونده: <span dir="ltr">{{ $patientUser->patient_code ?? '—' }}</span></div>
    </div>
    <span class="status-pill status-ok">پنل فعال</span>
  </div>

  <div class="dash-grid">
    {{-- ================= Main column ================= --}}
    <div class="stack">
      {{-- Next appointment card --}}
      <section class="next-card" aria-labelledby="nextAppointmentTitle">
        <div class="next-card-head">
          <div>
            <div class="next-kicker">نوبت بعدی شما</div>
            <h2 class="next-service" id="nextAppointmentTitle">{{ $nextAppointment->service_name }}</h2>
            <div class="next-service-sub">{{ $nextAppointment->service_note }}</div>
          </div>
          <x-patient.status-badge :status="$nextStatus" type="appointment" />
        </div>

        <div class="next-when">
          <div class="date-tile" aria-hidden="true">
            <div class="date-tile-day">{{ $nextAppointment->day_number }}</div>
            <div class="date-tile-month">{{ $nextAppointment->month_label }}</div>
          </div>
          <div class="next-when-main">
            <div class="next-when-date">{{ $nextAppointment->date_label }} · {{ $nextAppointment->countdown }}</div>
            <div class="next-when-time">ساعت {{ $nextAppointment->time_label }}</div>
          </div>
          <div class="next-when-branch">
            <div>{{ $nextAppointment->branch_name }}</div>
            <div>{{ $nextAppointment->doctor_name }}</div>
          </div>
        </div>

        <div class="meta-grid">
          <div>
            <div class="meta-item-label">کد رهگیری نوبت</div>
            <div class="meta-item-value d-flex align-items-center gap-1 flex-wrap">
              <span class="code-chip" dir="ltr">{{ $nextAppointment->booking_code }}</span>
              <button type="button"
                      class="copy-btn"
                      data-copy="{{ $nextAppointment->booking_code }}"
                      data-copy-message="کد نوبت کپی شد"
                      aria-label="کپی کد نوبت {{ $nextAppointment->booking_code }}">
                📋 کپی
              </button>
            </div>
          </div>
          <div>
            <div class="meta-item-label">کد نسخه / ارجاع</div>
            <div class="meta-item-value d-flex align-items-center gap-1 flex-wrap">
              @if(!empty($nextAppointment->referral_tracking_code))
                <span class="code-chip" dir="ltr">{{ $nextAppointment->referral_tracking_code }}</span>
                <button type="button"
                        class="copy-btn"
                        data-copy="{{ $nextAppointment->referral_tracking_code }}"
                        data-copy-message="کد نسخه کپی شد"
                        aria-label="کپی کد نسخه {{ $nextAppointment->referral_tracking_code }}">
                  📋 کپی
                </button>
              @else
                <span class="text-muted small">ثبت نشده</span>
              @endif
            </div>
          </div>
          <div>
            <div class="meta-item-label">نوع مراجعه</div>
            <div class="meta-item-value">
              @if($showDiscount)
                رزرو آنلاین با {{ $discountPercent }}٪ تخفیف
              @else
                رزرو آنلاین (پرداخت بیعانهٔ رزرو نوبت)
              @endif
            </div>
          </div>
          <div>
            <div class="meta-item-label">وضعیت پرداخت</div>
            <div class="meta-item-value">{{ $depositOnly ? 'بیعانه پرداخت‌شده (آنلاین)' : 'پرداخت‌شده (آنلاین)' }}</div>
          </div>
        </div>

        <div class="btn-row">
          <a href="{{ Route::has('patient.appointments.index') ? route('patient.appointments.index') : '#' }}"
             class="btn-p btn-p-primary">جزئیات و مدیریت نوبت</a>
          <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}"
             class="btn-p btn-p-soft">جواب‌های تصویربرداری</a>
        </div>
      </section>

      {{-- awaiting_call clarity --}}
      @if($nextStatus === 'awaiting_call')
        <div class="callout callout-accent" role="note">
          <span class="callout-icon" aria-hidden="true">📞</span>
          <div>
            <div class="callout-title">نوبت شما در انتظار تماس پذیرش است</div>
            درخواست رزرو شما ثبت شده اما هنوز <strong>نهایی نشده است</strong>؛ پذیرش تابان تا چند ساعت آینده (در ساعات کاری) برای
            تأیید جزئیات و هماهنگی آمادگی اسکن با شما تماس می‌گیرد. تا آن زمان نیازی به پرداخت آنلاین نیست
            @if($allowCancellation)
              و می‌توانید این درخواست را لغو کنید.
            @else
              ؛ برای هماهنگی با پذیرش کلینیک به شماره <a href="tel:{{ $clinicPhoneTel }}" dir="ltr">{{ $clinicPhone }}</a> تماس بگیرید.
            @endif
          </div>
        </div>
      @endif

      {{-- Secondary request awaiting call --}}
      @if(!empty($awaitingCallAppointment) && ($awaitingCallAppointment->booking_code ?? '') !== ($nextAppointment->booking_code ?? ''))
        <div class="callout callout-warn" role="note">
          <span class="callout-icon" aria-hidden="true">☎️</span>
          <div>
            <div class="callout-title">یک درخواست در انتظار تماس پذیرش</div>
            <div class="mb-1">
              «{{ $awaitingCallAppointment->service_name }}» — {{ $awaitingCallAppointment->date_label }}، ساعت {{ $awaitingCallAppointment->time_label }}
              <span class="code-chip ms-1" dir="ltr">{{ $awaitingCallAppointment->booking_code }}</span>
            </div>
            {{ $awaitingCallAppointment->phone_note }}
            <div class="mt-2">
              <a href="{{ Route::has('patient.appointments.index') ? route('patient.appointments.index') : '#' }}"
                 class="btn-p btn-p-sm btn-p-soft">مشاهده در نوبت‌های من</a>
            </div>
          </div>
        </div>
      @endif

      {{-- Scan prep checklist --}}
      @if(!empty($nextAppointment->prep_items))
        <x-patient.prep-card
          :title="'آمادگی قبل از ' . $nextAppointment->service_name"
          :items="$nextAppointment->prep_items"
          :note="$nextAppointment->prep_note ?? null"
          :requires-referral="$nextAppointment->requires_referral ?? false"
          :requires-form="$nextAppointment->requires_form ?? false"
        />
      @endif

      {{-- Online booking CTA (discount only when the clinic shows prices) --}}
      @if($showDiscount)
        <section class="discount-cta" aria-labelledby="discountCtaTitle">
          <div class="discount-cta-copy">
            <span class="discount-cta-kicker">🎁 تخفیف ویژه رزرو آنلاین</span>
            <h2 class="discount-cta-title" id="discountCtaTitle">{{ $discountPercent }}٪ تخفیف برای رزرو آنلاین نوبت</h2>
            <p class="discount-cta-text">
              خدمت را انتخاب کنید، زمان را از اسلات‌های آزاد برگزینید و بدون تماس تلفنی نوبت‌تان را نهایی کنید.
              مبلغ تخفیف همان لحظه در فاکتور شما ثبت می‌شود.
            </p>
          </div>
          <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
             class="btn-p btn-p-white">رزرو نوبت آنلاین</a>
        </section>
      @else
        <section class="discount-cta" aria-labelledby="bookingCtaTitle">
          <div class="discount-cta-copy">
            <span class="discount-cta-kicker">💳 رزرو آنلاین نوبت</span>
            <h2 class="discount-cta-title" id="bookingCtaTitle">نوبت‌تان را آنلاین رزرو کنید</h2>
            <p class="discount-cta-text">
              خدمت و زمان را انتخاب کنید و بیعانهٔ رزرو نوبت را آنلاین بپردازید. هزینهٔ نهایی بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود
              و پذیرش برای راهنمایی و تأیید با شما تماس می‌گیرد.
            </p>
          </div>
          <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
             class="btn-p btn-p-white">رزرو نوبت آنلاین</a>
        </section>
      @endif

      {{-- Latest records --}}
      <section class="p-card" aria-labelledby="latestRecordsTitle">
        <div class="p-card-header">
          <h2 class="p-card-title" id="latestRecordsTitle">🩻 آخرین جواب‌های تصویربرداری</h2>
          <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}" class="p-card-link">
            مشاهده همه ←
          </a>
        </div>

        @forelse($latestRecords as $record)
          @php $rStatus = $record->status instanceof \BackedEnum ? $record->status->value : (string) $record->status; @endphp
          <div class="d-flex align-items-center justify-content-between gap-2 mb-2 flex-wrap" style="padding-bottom: 10px; border-bottom: 1px dashed var(--line);">
            <div>
              <div class="fw-bold">{{ $record->title }}</div>
              <div class="small text-muted">{{ $record->recorded_at_label }} · {{ $record->files_count }} فایل</div>
            </div>
            @if($rStatus === 'published')
              <span class="status-pill status-ok">منتشر شده</span>
            @else
              <span class="status-pill status-warn">در انتظار گزارش</span>
            @endif
          </div>
        @empty
          <div class="text-muted small">هنوز جوابی برای نمایش ندارید.</div>
        @endforelse

        <div class="mt-3">
          <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}" class="btn-p btn-p-soft btn-p-sm">
            ورود به پرونده تصویربرداری
          </a>
        </div>
      </section>
    </div>

    {{-- ================= Side column (desktop) ================= --}}
    <aside class="dash-side" aria-label="دسترسی سریع">
      <section class="p-card">
        <div class="p-card-header">
          <h2 class="p-card-title">⚡ دسترسی سریع</h2>
        </div>
        <div class="quick-grid">
          <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}" class="quick-link">
            <span class="quick-link-top">
              <span class="quick-icon" aria-hidden="true">🩻</span>
              @if($recordsBadge)
                <span class="side-badge side-badge-new">{{ $recordsBadge }} جدید</span>
              @endif
            </span>
            <span class="quick-title">جواب‌های تصویربرداری</span>
            <span class="quick-sub">دانلود امن گزارش‌های منتشرشده</span>
          </a>

          <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}" class="quick-link">
            <span class="quick-link-top">
              <span class="quick-icon" aria-hidden="true">✨</span>
              @if($showDiscount)
                <span class="discount-chip">{{ $discountPercent }}٪</span>
              @endif
            </span>
            <span class="quick-title">رزرو نوبت آنلاین</span>
            <span class="quick-sub">انتخاب خدمت، زمان و پرداخت بیعانه</span>
          </a>

          <a href="{{ Route::has('patient.appointments.index') ? route('patient.appointments.index') : '#' }}" class="quick-link">
            <span class="quick-link-top">
              <span class="quick-icon" aria-hidden="true">📅</span>
            </span>
            <span class="quick-title">نوبت‌های من</span>
            <span class="quick-sub">پیش‌رو، گذشته و هماهنگی با پذیرش</span>
          </a>

          <a href="{{ Route::has('patient.payments.index') ? route('patient.payments.index') : '#' }}" class="quick-link">
            <span class="quick-link-top">
              <span class="quick-icon" aria-hidden="true">💳</span>
            </span>
            <span class="quick-title">پرداخت‌ها</span>
            <span class="quick-sub">تاریخ مالی و وضعیت پرداخت‌ها</span>
          </a>
        </div>
      </section>

      <section class="p-card">
        <div class="p-card-header">
          <h2 class="p-card-title">☎️ نیاز به راهنمایی دارید؟</h2>
        </div>
        <p class="small text-muted mb-3" style="line-height: 1.8;">
          برای تغییر زمان نوبت‌های نیازمند تماس، هماهنگی آمادگی اسکن یا هر سؤال دیگر با پذیرش تابان تماس بگیرید.
        </p>
        <a href="tel:+981133032510" class="btn-p btn-p-sage btn-p-block" dir="ltr">۰۱۱۳۳۰۳۲۵۱۰</a>
        <div class="small text-muted mt-2">شنبه تا چهارشنبه ۸ تا ۱۹ · پنجشنبه ۸ تا ۱۳</div>
      </section>
    </aside>
  </div>
@endsection
