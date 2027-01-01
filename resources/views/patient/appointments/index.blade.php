@extends('patient.layouts.master')

@section('title', 'نوبت‌های من')
@section('page_title', 'نوبت‌های من')
@section('page_subtitle', 'نوبت‌های پیش‌رو و گذشته، کد نسخه/ارجاع و اطلاعات هماهنگی با پذیرش')
@section('page_actions')
  <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
     class="btn-p btn-p-accent btn-p-sm">{{ (($showPrices ?? false) && !($depositOnly ?? false)) ? '＋ رزرو نوبت آنلاین (۲۰٪ تخفیف)' : '＋ رزرو نوبت آنلاین' }}</a>
@endsection

@php
  $allowCancellation = $allowCancellation ?? \App\Support\ClinicSettings::allowPatientCancellation();
  $clinicPhone = \App\Support\ClinicSettings::clinicPhonePersian();
  $clinicPhoneTel = \App\Support\ClinicSettings::clinicPhoneTel();
  $showDiscount = ($showPrices ?? false) && ! ($depositOnly ?? false);
  // ---------------------------------------------------------------------
  // Placeholder data — replace with:
  //   $upcomingAppointments, $pastAppointments, $cancellationPolicy
  // ---------------------------------------------------------------------
  $upcomingAppointments = $upcomingAppointments ?? [
    (object) [
      'id' => 41,
      'booking_code' => 'TB-1405-084',
      'service_name' => 'ام‌آر‌آی زانو راست (MRI Knee – بدون تزریق)',
      'date_label' => 'شنبه ۱۲ دی ۱۴۰۵',
      'time_label' => '۱۴:۳۰ تا ۱۵:۰۰',
      'branch_name' => 'شعبه مرکزی تابان',
      'doctor_name' => 'دکتر سارا محمدی',
      'status' => 'confirmed',
      'referral_tracking_code' => 'RX-774291',
      'referring_doctor_name' => 'دکتر امیر حسینی',
      'can_cancel' => true,
      'cancel_policy' => 'لغو رایگان تا ۲۴ ساعت قبل از نوبت (تا جمعه ۱۱ دی، ساعت ۱۴:۳۰).',
    ],
    (object) [
      'id' => 42,
      'booking_code' => 'TB-1405-090',
      'service_name' => 'سی‌تی‌اسکن سینوس‌ها (CT Sinus)',
      'date_label' => 'یکشنبه ۱۴ دی ۱۴۰۵',
      'time_label' => '۱۰:۰۰ تا ۱۰:۲۰',
      'branch_name' => 'شعبه مرکزی تابان',
      'doctor_name' => null,
      'status' => 'awaiting_call',
      'referral_tracking_code' => null,
      'referring_doctor_name' => null,
      'can_cancel' => true,
      'cancel_policy' => 'این درخواست هنوز نهایی نشده و لغو آن رایگان است.',
    ],
  ];

  $pastAppointments = $pastAppointments ?? [
    (object) [
      'id' => 33,
      'booking_code' => 'TB-1405-071',
      'service_name' => 'ام‌آر‌آی مچ دست راست',
      'date_label' => '۲۸ آذر ۱۴۰۵',
      'time_label' => '۱۱:۰۰',
      'branch_name' => 'شعبه مرکزی تابان',
      'doctor_name' => 'دکتر سارا محمدی',
      'status' => 'completed',
      'can_cancel' => false,
      'has_result' => true,
    ],
    (object) [
      'id' => 24,
      'booking_code' => 'TB-1405-051',
      'service_name' => 'سونوگرافی شکم و لگن',
      'date_label' => '۲ آذر ۱۴۰۵',
      'time_label' => '۰۹:۳۰',
      'branch_name' => 'شعبه مرکزی تابان',
      'doctor_name' => 'دکتر نگار کریمی',
      'status' => 'cancelled',
      'can_cancel' => false,
      'has_result' => false,
    ],
    (object) [
      'id' => 17,
      'booking_code' => 'TB-1405-038',
      'service_name' => 'سی‌تی‌اسکن ریه',
      'date_label' => '۱۸ آبان ۱۴۰۵',
      'time_label' => '۱۶:۰۰',
      'branch_name' => 'شعبه مرکزی تابان',
      'doctor_name' => null,
      'status' => 'no_show',
      'can_cancel' => false,
      'has_result' => false,
    ],
  ];

  $policyText = $cancellationPolicy ?? 'لغو نوبت تا ۲۴ ساعت قبل از زمان نوبت رایگان است و در صورت پرداخت آنلاین، کل مبلغ به حساب شما بازمی‌گردد. پس از پایان این مهلت، لغو نوبت مشمول کسر هزینه طبق قوانین کلینیک است.';
@endphp

@section('content')
  {{-- Cancellation / reception contact info --}}
  <div class="policy-box mb-3">
    <span aria-hidden="true">{{ $allowCancellation ? '↩️' : 'ℹ️' }}</span>
    <div>
      @if($allowCancellation)
        <strong>قانون لغو نوبت:</strong> {{ $policyText }}
        نوبت‌هایی که وضعیت «در انتظار تماس پذیرش» دارند هنوز نهایی نشده‌اند و لغو آن‌ها رایگان است.
      @else
        <strong>لغو آنلاین نوبت فعال نیست:</strong> {{ $policyText }}
        <div class="mt-1"><a href="tel:{{ $clinicPhoneTel }}" dir="ltr">{{ $clinicPhone }}</a></div>
      @endif
    </div>
  </div>

  {{-- Tabs: upcoming / past --}}
  <div class="p-tabs" role="tablist" aria-label="نوبت‌های من" data-tabs="#appointmentsPanels">
    <button type="button" class="p-tab is-active" role="tab" id="tabUpcoming" aria-controls="panelUpcoming"
            aria-selected="true" data-tab="upcoming">
      نوبت‌های پیش‌رو
      <span class="discount-chip ms-1">{{ count($upcomingAppointments) }}</span>
    </button>
    <button type="button" class="p-tab" role="tab" id="tabPast" aria-controls="panelPast"
            aria-selected="false" data-tab="past" tabindex="-1">
      گذشته و لغوشده
      <span class="discount-chip ms-1">{{ count($pastAppointments) }}</span>
    </button>
  </div>

  <div id="appointmentsPanels">
    {{-- ===================== Upcoming ===================== --}}
    <div class="stack" id="panelUpcoming" role="tabpanel" aria-labelledby="tabUpcoming" data-tab-panel="upcoming">
      @forelse($upcomingAppointments as $appointment)
        @php
          $statusValue = $appointment->status instanceof \BackedEnum ? $appointment->status->value : (string) $appointment->status;
          $cancelUrl = Route::has('patient.appointments.cancel')
            ? route('patient.appointments.cancel', $appointment->id ?? 0)
            : '#';
        @endphp

        <article class="appt-card" aria-label="نوبت {{ $appointment->service_name }}">
          <div class="appt-card-top">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <span class="code-chip" dir="ltr">{{ $appointment->booking_code }}</span>
              <button type="button" class="copy-btn"
                      data-copy="{{ $appointment->booking_code }}"
                      data-copy-message="کد نوبت کپی شد"
                      aria-label="کپی کد نوبت {{ $appointment->booking_code }}">📋 کپی کد</button>
              @if(!empty($appointment->referral_tracking_code))
                <span class="discount-chip">نسخه ثبت‌شده</span>
              @endif
            </div>
            <x-patient.status-badge :status="$appointment->status" type="appointment" />
          </div>

          <h2 class="appt-title">{{ $appointment->service_name }}</h2>

          <div class="appt-meta">
            <span>📅 {{ $appointment->date_label }}</span>
            <span>🕐 {{ $appointment->time_label }}</span>
            <span>🏢 {{ $appointment->branch_name }}</span>
            @if(!empty($appointment->doctor_name))
              <span>👨‍⚕️ {{ $appointment->doctor_name }}</span>
            @endif
          </div>

          @if($statusValue === 'awaiting_call')
            <div class="callout callout-accent mb-3">
              <span class="callout-icon" aria-hidden="true">📞</span>
              <div>
                <div class="callout-title">در انتظار تماس پذیرش</div>
                این درخواست ثبت شده اما هنوز نهایی نیست. پذیرش تابان در ساعات کاری برای تأیید جزئیات و آمادگی اسکن با شما تماس می‌گیرد.
                @if($allowCancellation)
                  لازم نیست منتظر بمانید؛ اگر منصرف شدید می‌توانید همین حالا لغو کنید.
                @else
                  اگر منصرف شدید، برای هماهنگی با پذیرش کلینیک به شماره <a href="tel:{{ $clinicPhoneTel }}" dir="ltr">{{ $clinicPhone }}</a> تماس بگیرید.
                @endif
              </div>
            </div>
          @endif

          @if(!empty($appointment->referral_tracking_code))
            <div class="appt-ref">
              <span>📄 کد نسخه / ارجاع:</span>
              <span class="code-chip" dir="ltr">{{ $appointment->referral_tracking_code }}</span>
              <button type="button" class="copy-btn"
                      data-copy="{{ $appointment->referral_tracking_code }}"
                      data-copy-message="کد نسخه کپی شد"
                      aria-label="کپی کد نسخه {{ $appointment->referral_tracking_code }}">📋 کپی</button>
              @if(!empty($appointment->referring_doctor_name))
                <span>· پزشک ارجاع‌دهنده: {{ $appointment->referring_doctor_name }}</span>
              @endif
            </div>
          @endif

          <div class="appt-actions">
            <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}"
               class="btn-p btn-p-sm btn-p-soft">🩻 جواب‌ها</a>

            @if($allowCancellation && ($appointment->can_cancel ?? false))
              <button type="button"
                      class="btn-p btn-p-sm btn-p-danger"
                      data-cancel-trigger
                      data-cancel-code="{{ $appointment->booking_code }}"
                      data-cancel-service="{{ $appointment->service_name }}"
                      data-cancel-url="{{ $cancelUrl }}"
                      data-cancel-policy="{{ $appointment->cancel_policy ?? '' }}"
                      aria-haspopup="dialog"
                      aria-controls="cancelModal">
                لغو نوبت
              </button>
            @elseif(! $allowCancellation)
              <span class="status-pill status-neutral">لغو آنلاین غیرفعال — تماس با پذیرش: <a href="tel:{{ $clinicPhoneTel }}" dir="ltr">{{ $clinicPhone }}</a></span>
            @endif
          </div>
        </article>
      @empty
        <div class="empty-state">
          <div class="empty-state-icon" aria-hidden="true">📅</div>
          <div class="fw-bold mb-2">نوبت پیش‌رویی ندارید</div>
          <div class="mb-3">
            @if($showDiscount)
              همین حالا نوبت‌تان را آنلاین رزرو کنید و از ۲۰٪ تخفیف بهره‌مند شوید.
            @else
              همین حالا نوبت‌تان را آنلاین رزرو کنید؛ پرداخت آنلاین به‌صورت بیعانهٔ رزرو نوبت است.
            @endif
          </div>
          <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
             class="btn-p btn-p-primary">رزرو نوبت آنلاین</a>
        </div>
      @endforelse
    </div>

    {{-- ===================== Past ===================== --}}
    <div class="stack" id="panelPast" role="tabpanel" aria-labelledby="tabPast" data-tab-panel="past" hidden>
      @forelse($pastAppointments as $appointment)
        @php
          $pastStatus = $appointment->status instanceof \BackedEnum ? $appointment->status->value : (string) $appointment->status;
        @endphp

        <article class="appt-card" aria-label="نوبت {{ $appointment->service_name }}">
          <div class="appt-card-top">
            <span class="code-chip" dir="ltr">{{ $appointment->booking_code }}</span>
            <x-patient.status-badge :status="$appointment->status" type="appointment" />
          </div>
          <h2 class="appt-title">{{ $appointment->service_name }}</h2>
          <div class="appt-meta">
            <span>📅 {{ $appointment->date_label }}</span>
            <span>🕐 {{ $appointment->time_label }}</span>
            <span>🏢 {{ $appointment->branch_name }}</span>
            @if(!empty($appointment->doctor_name))
              <span>👨‍⚕️ {{ $appointment->doctor_name }}</span>
            @endif
          </div>
          <div class="appt-actions">
            @if(($appointment->has_result ?? false) || $pastStatus === 'completed')
              <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}"
                 class="btn-p btn-p-sm btn-p-sage">🩻 مشاهده جواب</a>
            @endif
            <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
               class="btn-p btn-p-sm btn-p-soft">🔁 رزرو مجدد</a>
          </div>
        </article>
      @empty
        <div class="empty-state">
          <div class="empty-state-icon" aria-hidden="true">🗂️</div>
          <div>هنوز نوبت گذشته‌ای ثبت نشده است.</div>
        </div>
      @endforelse
    </div>
  </div>
@endsection

@push('modals')
  @if($allowCancellation)
  {{-- Cancellation confirmation modal (bottom sheet on mobile) --}}
  <div class="p-modal" id="cancelModal" role="dialog" aria-modal="true" aria-labelledby="cancelModalTitle" hidden>
    <button type="button" class="p-modal-backdrop" data-modal-backdrop aria-label="بستن پنجره"></button>
    <div class="p-modal-sheet">
      <div class="p-modal-head">
        <h2 class="p-modal-title" id="cancelModalTitle">لغو نوبت</h2>
        <button type="button" class="icon-btn" data-modal-close aria-label="بستن">✕</button>
      </div>

      <p class="p-modal-text" data-cancel-target>آیا از لغو این نوبت مطمئن هستید؟</p>

      <div class="callout callout-warn mb-3">
        <span class="callout-icon" aria-hidden="true">💡</span>
        <div>
          در صورت پرداخت آنلاین، مبلغ قابل استرداد طبق قانون لغو (مهلت ۲۴ ساعته) محاسبه و به حساب شما بازگردانده می‌شود.
          نتیجه استرداد را می‌توانید در بخش «پرداخت‌ها» پیگیری کنید.
        </div>
      </div>

      <form id="cancelAppointmentForm" method="POST" action="#" novalidate>
        @csrf
        @method('DELETE')

        <div class="field">
          <label class="form-label" for="cancelReason">دلیل لغو (اختیاری)</label>
          <select id="cancelReason" name="reason" class="form-select">
            <option value="">انتخاب کنید…</option>
            <option value="schedule">زمان نوبت برایم مناسب نیست</option>
            <option value="medical">مشکل پزشکی یا آمادگی اسکن</option>
            <option value="rebooked">نوبت دیگری گرفتم</option>
            <option value="other">سایر</option>
          </select>
        </div>

        <label class="check-row" for="cancelConfirmCheck">
          <input type="checkbox" id="cancelConfirmCheck" name="confirm_cancel" value="1">
          <span>قوانین لغو نوبت را خواندم و می‌پذیرم؛ می‌دانم که پس از لغو، این زمان ممکن است به بیمار دیگری اختصاص یابد.</span>
        </label>

        <div class="form-error" data-cancel-error role="alert" hidden></div>

        <div class="p-modal-actions">
          <button type="button" class="btn-p btn-p-soft" data-modal-close>انصراف</button>
          <button type="submit" class="btn-p btn-p-danger">تأیید و لغو نوبت</button>
        </div>
      </form>
    </div>
  </div>
  @endif
@endpush
