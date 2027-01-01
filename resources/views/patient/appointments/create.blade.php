@extends('patient.layouts.master')

@section('title', 'رزرو نوبت آنلاین')
@section('page_title', 'رزرو نوبت آنلاین')
@section('page_subtitle', 'چهار قدم ساده تا ثبت نوبت آنلاین')

@php
  // Controller variables:
  //   $branches, $services, $savedInsurances, $onlineDiscountPercent, $holdMinutes, $slotDays,
  //   $showPrices, $depositOnly
  $showPrices = $showPrices ?? \App\Support\ClinicSettings::showServicePrices();
  $depositOnly = $depositOnly ?? \App\Support\ClinicSettings::isDepositOnly();
  $allowCancellation = $allowCancellation ?? \App\Support\ClinicSettings::allowPatientCancellation();
  $clinicPhone = \App\Support\ClinicSettings::clinicPhonePersian();
  $showDiscount = $showPrices && ! $depositOnly;
  $discountPercent = $showDiscount ? (int) ($onlineDiscountPercent ?? 20) : 0;
  $holdMinutes = (int) ($holdMinutes ?? 15);
  $slotDays = $slotDays ?? [];
  $firstService = $services[0] ?? null;
  $firstDay = $slotDays[0] ?? null;
@endphp

@section('content')
  @if($showDiscount)
    <div class="callout callout-info mb-3" role="note">
      <span class="callout-icon" aria-hidden="true">🎁</span>
      <div>
        <div class="callout-title">تخفیف {{ $discountPercent }}٪ رزرو آنلاین به‌صورت خودکار اعمال می‌شود</div>
        مبلغ تخفیف همان لحظه رزرو در فاکتور و «اسنپ‌شات» نوبت شما ثبت می‌شود؛ بنابراین اگر تعرفه‌ها یا درصد تخفیف در آینده تغییر کند، مبلغ توافق‌شده نوبت شما تغییر نمی‌کند.
      </div>
    </div>
  @else
    <div class="callout callout-info mb-3" role="note">
      <span class="callout-icon" aria-hidden="true">💳</span>
      <div>
        <div class="callout-title">پرداخت آنلاین به‌صورت «بیعانهٔ رزرو نوبت» است</div>
        @if($depositOnly)
          مبلغی که هنگام رزرو آنلاین پرداخت می‌کنید همان بیعانهٔ ثابت هر خدمت است و هزینهٔ نهایی خدمت (بسته به بیمه و نوع خدمت) در پذیرش کلینیک محاسبه می‌شود.
        @else
          هزینهٔ نهایی بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود.
        @endif
        قبل از قطعی شدن نوبت، پذیرش کلینیک برای راهنمایی و تأیید با شما تماس می‌گیرد.
      </div>
    </div>
  @endif

  <div class="callout callout-info mb-3" role="note">
    <span class="callout-icon" aria-hidden="true">📞</span>
    <div>
      <div class="callout-title">قبل از قطعی شدن نوبت با شما تماس می‌گیریم</div>
      پس از ثبت درخواست، پذیرش کلینیک برای راهنمایی و تأیید مشخصات با شما تماس می‌گیرد.
      فرم اطلاعات تکمیلی (وزن، پلاتین، بارداری و…) به‌صورت حضوری در پذیرش تکمیل می‌شود.
    </div>
  </div>

  @if(empty($services) || empty($branches))
    <div class="empty-state">
      <div class="empty-state-icon" aria-hidden="true">🩻</div>
      <div class="fw-bold mb-2">رزرو آنلاین هنوز برای خدمتی فعال نشده است</div>
      <div class="mb-3">
        در حال حاضر خدمت فعالی با گزینه «رزرو آنلاین» وجود ندارد. لطفاً با پذیرش تابان تماس بگیرید یا کمی بعد دوباره تلاش کنید.
      </div>
      <a href="tel:+981133032510" class="btn-p btn-p-primary" dir="ltr">۰۱۱۳۳۰۳۲۵۱۰</a>
    </div>
  @else
  <form method="POST"
        action="{{ Route::has('patient.appointments.store') ? route('patient.appointments.store') : '#' }}"
        enctype="multipart/form-data"
        data-wizard
        id="bookingWizardForm"
        aria-label="فرم رزرو نوبت آنلاین">

    @csrf

    {{-- Stepper --}}
    <div class="wizard-steps" aria-hidden="true">
      <div class="wizard-step is-active" data-step-indicator="1">
        <span class="wizard-step-dot">۱</span>
        <span>شعبه و خدمت</span>
      </div>
      <div class="wizard-step" data-step-indicator="2">
        <span class="wizard-step-dot">۲</span>
        <span>انتخاب زمان</span>
      </div>
      <div class="wizard-step" data-step-indicator="3">
        <span class="wizard-step-dot">۳</span>
        <span>ایمنی و بیمه</span>
      </div>
      <div class="wizard-step" data-step-indicator="4">
        <span class="wizard-step-dot">۴</span>
        <span>پرداخت</span>
      </div>
    </div>
    <div class="wizard-progress" aria-hidden="true">
      <div class="wizard-progress-bar" data-wizard-progress></div>
    </div>

    {{-- ============================================================
         STEP 1 — Branch & Service + discount preview
         ============================================================ --}}
    <section class="p-card wizard-panel" data-step="1" aria-labelledby="wizardTitle1">
      <h2 class="wizard-panel-title" id="wizardTitle1" tabindex="-1">۱. شعبه و خدمت را انتخاب کنید</h2>
      <p class="wizard-panel-sub">
        @if($showDiscount)
          خدمت مورد نظر را برگزینید؛ قیمت با تخفیف آنلاین همان‌جا نمایش داده می‌شود.
        @else
          خدمت مورد نظر را برگزینید؛ مبلغ قابل پرداخت امروز به‌صورت «بیعانهٔ رزرو نوبت» نمایش داده می‌شود.
        @endif
      </p>

      <div class="field">
        <label class="form-label" for="branchId">شعبه</label>
        <select name="clinic_branch_id" id="branchId" class="form-select" required>
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}">{{ $branch->name }}@if(!empty($branch->address)) — {{ $branch->address }}@endif</option>
          @endforeach
        </select>
      </div>

      <div class="field">
        <span class="form-label" id="serviceLabel">خدمت تصویربرداری</span>
        <div class="choice-grid" role="radiogroup" aria-labelledby="serviceLabel">
          @foreach($services as $index => $service)
            <label class="choice-card {{ $index === 0 ? 'is-selected' : '' }}">
              <input type="radio"
                     name="service_id"
                     value="{{ $service->id }}"
                     class="choice-input"
                     data-service-choice
                     data-service-name="{{ $service->name }}"
                     @if($showPrices)
                     data-price-original="{{ $service->price_original_label }}"
                     data-price-discounted="{{ $service->price_discounted_label }}"
                     data-price-saving="{{ $service->price_saving_label }}"
                     @else
                     data-price-original="{{ $service->deposit_label }}"
                     data-price-discounted="{{ $service->deposit_label }}"
                     data-price-saving=""
                     @endif
                     @checked($index === 0)
                     required>
              <span class="choice-body">
                <span class="choice-radio" aria-hidden="true"></span>
                <span class="choice-info" style="flex: 1;">
                  <span class="choice-title">{{ $service->name }}</span>
                  <span class="choice-desc">{{ $service->description }}</span>
                </span>
                <span class="choice-price">
                  @if($showPrices)
                    @if(!empty($service->price_saving_label))
                      <span class="price-old">{{ $service->price_original_label }}</span>
                    @endif
                    <span class="price-new">{{ $service->price_discounted_label }}</span>
                  @else
                    <span class="price-new">بیعانه: {{ $service->deposit_label }}</span>
                  @endif
                </span>
              </span>
            </label>
          @endforeach
        </div>
        <p class="form-hint">
          @if($showDiscount)
            قیمت‌ها نهایی و شامل تخفیف {{ $discountPercent }}٪ رزرو آنلاین هستند. خدماتی که نیاز به تماس پذیرش دارند با وضعیت «در انتظار تماس پذیرش» ثبت می‌شوند و در آن مرحله پرداخت آنلاین انجام نمی‌شود.
          @elseif($depositOnly)
            مبلغ نمایش‌داده‌شده «بیعانهٔ رزرو نوبت» است؛ هزینهٔ نهایی بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود. خدماتی که نیاز به تماس پذیرش دارند با وضعیت «در انتظار تماس پذیرش» ثبت می‌شوند و در آن مرحله پرداخت آنلاین انجام نمی‌شود.
          @else
            هزینهٔ نهایی بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود.
          @endif
        </p>
      </div>

      @if($showDiscount)
        <div class="callout callout-success">
          <span class="callout-icon" aria-hidden="true">🏷️</span>
          <div>
            <div class="callout-title">پیش‌نمایش تخفیف شما</div>
            با انتخاب خدمت در بالا، مبلغ اصلی و مبلغ پس از تخفیف {{ $discountPercent }}٪ در خلاصه پرداخت (قدم ۴) به‌روز می‌شود.
          </div>
        </div>
      @endif

      <div class="wizard-nav">
        <button type="button" class="btn-p btn-p-primary" data-wizard-next>
          مرحله بعد: انتخاب زمان ←
        </button>
      </div>
    </section>

    {{-- ============================================================
         STEP 2 — Slot selection + hold timer notice
         ============================================================ --}}
    <section class="p-card wizard-panel" data-step="2" aria-labelledby="wizardTitle2" hidden>
      <h2 class="wizard-panel-title" id="wizardTitle2" tabindex="-1">۲. زمان نوبت را انتخاب کنید</h2>
      <p class="wizard-panel-sub">روز و ساعت آزاد را انتخاب کنید. پس از تأیید، زمان به مدت {{ $holdMinutes }} دقیقه برای شما نگه داشته می‌شود.</p>

      @if(empty($slotDays))
        <div class="empty-state">
          <div class="empty-state-icon" aria-hidden="true">🗓️</div>
          <div class="fw-bold mb-2">در حال حاضر زمان آزادی برای رزرو آنلاین وجود ندارد</div>
          <div>ساعات کاری شعبه برای روزهای پیش‌رو تکمیل نشده یا همه زمان‌ها تکمیل هستند. لطفاً بعداً تلاش کنید یا با پذیرش تماس بگیرید.</div>
        </div>
      @else
        <div class="day-strip" role="group" aria-label="انتخاب روز">
          @foreach($slotDays as $index => $day)
            <button type="button"
                    class="day-chip {{ $index === 0 ? 'is-selected' : '' }}"
                    data-day="{{ $day['key'] }}"
                    aria-pressed="{{ $index === 0 ? 'true' : 'false' }}">
              <span class="day-chip-name">{{ $day['weekday_label'] }}</span>
              <span class="day-chip-date">{{ $day['date_label'] }}</span>
            </button>
          @endforeach
        </div>

        <div class="field">
          <span class="form-label">ساعت‌های آزاد</span>
          <div class="slot-grid" role="group" aria-label="ساعت‌های آزاد">
            @foreach($slotDays as $index => $day)
              @foreach($day['slots'] as $slot)
                <button type="button"
                        class="slot-btn"
                        data-slot="{{ $slot['value'] }}"
                        data-slot-day="{{ $day['key'] }}"
                        aria-pressed="false"
                        @if(! $slot['available']) disabled @endif
                        @if($index !== 0) hidden @endif>
                  {{ $slot['time'] }}
                  @if(! empty($slot['caption']))
                    <span class="slot-caption">{{ $slot['caption'] }}</span>
                  @endif
                </button>
              @endforeach
            @endforeach
          </div>

          <input type="hidden" name="selected_slot" id="selectedSlot" value="{{ old('selected_slot') }}">
          <div class="form-error" data-slot-error role="alert" hidden>لطفاً یک زمان آزاد انتخاب کنید.</div>
          <p class="form-hint">
            زمان‌های نمایش‌داده‌شده بر اساس ساعات کاری شعبه و اولین خدمت فعال است؛ زمان دقیق پایان و آزادبودن اسلات برای خدمت و شعبه انتخابی شما هنگام ثبت نوبت دوباره سمت سرور بررسی می‌شود.
          </p>
        </div>
      @endif

      {{-- Hold timer notice --}}
      <div class="callout callout-warn" data-hold-notice hidden>
        <span class="callout-icon" aria-hidden="true">⏳</span>
        <div>
          <div class="callout-title d-flex align-items-center gap-2 flex-wrap">
            <span>زمان انتخابی به مدت {{ $holdMinutes }} دقیقه برای شما نگه داشته می‌شود</span>
            <span class="hold-timer" data-hold-timer data-hold-seconds="{{ $holdMinutes * 60 }}" hidden>
              <span class="hold-dot" aria-hidden="true"></span>
              <span>مهلت پرداخت:</span>
              <span class="timer-digits">15:00</span>
            </span>
          </div>
          اگر پرداخت را در این مهلت کامل نکنید، نوبت پرداخت‌نشده به‌طور خودکار آزاد می‌شود تا بیمار دیگری بتواند آن را رزرو کند
          (<span dir="ltr">hold_expires_at</span>).
          <div class="form-error" data-hold-expired role="alert" hidden>
            مهلت نگه‌داشتن این زمان به پایان رسید. لطفاً زمان دیگری انتخاب کنید یا صفحه را تازه کنید.
          </div>
        </div>
      </div>

      <div class="wizard-nav">
        <button type="button" class="btn-p btn-p-soft" data-wizard-prev>→ مرحله قبل</button>
        <button type="button" class="btn-p btn-p-primary" data-wizard-next>مرحله بعد: ایمنی و بیمه ←</button>
      </div>
    </section>

    {{-- ============================================================
         STEP 3 — Safety screening, referral upload, insurance
         ============================================================ --}}
    <section class="p-card wizard-panel" data-step="3" aria-labelledby="wizardTitle3" hidden>
      <h2 class="wizard-panel-title" id="wizardTitle3" tabindex="-1">۳. ایمنی، نسخه/ارجاع و بیمه</h2>
      <p class="wizard-panel-sub">پاسخ‌های صادقانه شما به تکنسین کمک می‌کند اسکن را ایمن انجام دهد. این اطلاعات محرمانه است.</p>

      <div class="field">
        <span class="form-label">غربالگری ایمنی</span>

        <div class="safety-box">
          <div class="safety-q" id="qPregnant">۱) آیا باردار هستید یا احتمال بارداری دارید؟</div>
          <div class="radio-row" role="radiogroup" aria-labelledby="qPregnant">
            <label class="radio-pill">
              <input type="radio" name="safety_pregnant" value="no" @checked(old('safety_pregnant', 'no') === 'no') required>
              <span>خیر</span>
            </label>
            <label class="radio-pill">
              <input type="radio" name="safety_pregnant" value="yes" @checked(old('safety_pregnant') === 'yes')>
              <span>بله</span>
            </label>
          </div>
        </div>

        <div class="safety-box">
          <div class="safety-q" id="qMetal">۲) آیا در بدن خود فلز، پروتز، پیس‌میکر، استنت یا کلیپ جراحی دارید؟</div>
          <div class="radio-row" role="radiogroup" aria-labelledby="qMetal">
            <label class="radio-pill">
              <input type="radio" name="safety_metal" value="no" @checked(old('safety_metal', 'no') === 'no') required>
              <span>خیر</span>
            </label>
            <label class="radio-pill">
              <input type="radio" name="safety_metal" value="yes" @checked(old('safety_metal') === 'yes')>
              <span>بله</span>
            </label>
          </div>
        </div>

        <div class="safety-box">
          <div class="safety-q" id="qContrast">۳) آیا مشکل کلیوی، دیابت، یا سابقه حساسیت به ماده حاجب / ید دارید؟</div>
          <div class="radio-row" role="radiogroup" aria-labelledby="qContrast">
            <label class="radio-pill">
              <input type="radio" name="safety_contrast" value="no" @checked(old('safety_contrast', 'no') === 'no') required>
              <span>خیر</span>
            </label>
            <label class="radio-pill">
              <input type="radio" name="safety_contrast" value="yes" @checked(old('safety_contrast') === 'yes')>
              <span>بله</span>
            </label>
          </div>
        </div>
      </div>

      <div class="field">
        <label class="form-label" for="referralTrackingCode">کد رهگیری نسخه الکترونیک / ارجاع (برای بیمه اجباری)</label>
        <input type="text"
               class="form-control"
               id="referralTrackingCode"
               name="referral_tracking_code"
               value="{{ old('referral_tracking_code') }}"
               dir="ltr"
               inputmode="latin"
               maxlength="64"
               data-referral-code
               placeholder="مثال: RX-774291">
        <p class="form-hint">اگر پزشک شما نسخه الکترونیک صادر کرده، کد رهگیری را وارد کنید. برای رزرو بیمه‌ای، کد رهگیری یا تصویر نسخه اجباری است؛ برای رزرو آزاد (بدون بیمه) اختیاری است.</p>
      </div>

      <div class="field">
        <label class="form-label" for="referringDoctorName">نام پزشک ارجاع‌دهنده (اختیاری)</label>
        <input type="text" class="form-control" id="referringDoctorName" name="referring_doctor_name" value="{{ old('referring_doctor_name') }}" placeholder="مثال: دکتر امیر حسینی">
      </div>

      <div class="field">
        <label class="form-label" for="referralFile">بارگذاری تصویر نسخه / برگه ارجاع (برای بیمه اجباری)</label>
        <label class="file-drop" for="referralFile">
          <span class="file-drop-icon" aria-hidden="true">📄</span>
          <span style="flex: 1; min-width: 0;">
            <input type="file" id="referralFile" name="referral_file" accept=".pdf,.jpg,.jpeg,.png" data-referral-file>
            <span class="form-hint" style="display:block;">فرمت PDF یا JPG/PNG، حداکثر ۵ مگابایت</span>
          </span>
        </label>
        <p class="form-hint">🔒 فایل نسخه فقط روی فضای خصوصی ذخیره می‌شود و تنها پرسنل مجاز کلینیک به آن دسترسی دارند؛ هیچ لینک عمومی برای آن ساخته نمی‌شود.</p>
      </div>

      <div class="field">
        <label class="form-label" for="patientInsuranceId">بیمه مورد استفاده برای این نوبت</label>
        <select name="patient_insurance_id" id="patientInsuranceId" class="form-select" data-insurance-select>
          <option value="">بدون بیمه — پرداخت آزاد (نیاز به نسخه ندارید)</option>
          @foreach($savedInsurances as $insurance)
            <option value="{{ $insurance->id }}" @selected(old('patient_insurance_id') === (string) $insurance->id)>{{ $insurance->label }}</option>
          @endforeach
        </select>
        <p class="form-hint">
          برای استفاده از بیمه، کد رهگیری نسخهٔ الکترونیک یا تصویر نسخه اجباری است.
          سهم بیمه پس از تأیید پذیرش نهایی می‌شود.
          @if($showDiscount)
            تخفیف {{ $discountPercent }}٪ رزرو آنلاین مستقل از بیمه روی تعرفه خدمت اعمال می‌شود.
          @endif
          اطلاعات بیمه خود را می‌توانید در بخش «اطلاعات من و بیمه‌ها» ویرایش کنید.
        </p>
        <div class="form-error" data-referral-required role="alert" hidden>برای استفاده از بیمه، کد رهگیری نسخهٔ الکترونیک یا تصویر نسخه اجباری است.</div>
      </div>

      <div class="callout callout-warn">
        <span class="callout-icon" aria-hidden="true">📋</span>
        <div>
          فرم اطلاعات تکمیلی (وزن، پلاتین، بارداری و…) به‌صورت حضوری در پذیرش تکمیل می‌شود؛ قبل از قطعی شدن نوبت هم پذیرش کلینیک برای راهنمایی و تأیید با شما تماس می‌گیرد.
        </div>
      </div>

      <div class="wizard-nav">
        <button type="button" class="btn-p btn-p-soft" data-wizard-prev>→ مرحله قبل</button>
        <button type="button" class="btn-p btn-p-primary" data-wizard-next>مرحله بعد: نمایش خلاصه و پرداخت ←</button>
      </div>
    </section>

    {{-- ============================================================
         STEP 4 — Summary & payment
         ============================================================ --}}
    <section class="p-card wizard-panel" data-step="4" aria-labelledby="wizardTitle4" hidden>
      <h2 class="wizard-panel-title" id="wizardTitle4" tabindex="-1">۴. خلاصه نوبت و پرداخت</h2>
      <p class="wizard-panel-sub">لطفاً اطلاعات را بررسی کنید. با تأیید و پرداخت، نوبت شما قطعی می‌شود.</p>

      <div class="summary-table mb-3" aria-label="فاکتور رزرو">
        <div class="summary-row">
          <span class="summary-label-sub">خدمت</span>
          <span class="val" data-summary-service>{{ $firstService->name ?? '—' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">شعبه</span>
          <span class="val">{{ $branches[0]->name ?? 'شعبه تابان' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">زمان نوبت</span>
          <span class="val">بر اساس زمان انتخاب‌شده در مرحله ۲</span>
        </div>
        @if($showDiscount)
          <div class="summary-row">
            <span>
              مبلغ اصلی خدمت
              <span class="summary-label-sub">تعرفه پایه بدون تخفیف</span>
            </span>
            <span class="val"><span class="price-old" style="display:inline; font-size:13px;" data-summary-original>{{ $firstService->price_original_label ?? '—' }}</span></span>
          </div>
          <div class="summary-row">
            <span>
              تخفیف رزرو آنلاین ({{ $discountPercent }}٪)
              <span class="summary-label-sub">ثبت‌شده در اسنپ‌شات نوبت (discount_source = online_booking)</span>
            </span>
            <span class="val-discount">− <span data-summary-saving>{{ $firstService->price_saving_label ?? '—' }}</span></span>
          </div>
          <div class="summary-row">
            <span>
              مبلغ پس از تخفیف
              <span class="summary-label-sub">مبنای پرداخت آنلاین</span>
            </span>
            <span class="val"><span data-summary-discounted>{{ $firstService->price_discounted_label ?? '—' }}</span></span>
          </div>
          <div class="summary-row">
            <span>
              سهم بیمه
              <span class="summary-label-sub">پس از تأیید پذیرش در مراجعه نهایی می‌شود</span>
            </span>
            <span class="val text-muted" style="font-weight: 600;">—</span>
          </div>
          <div class="summary-row total">
            <span>مبلغ قابل پرداخت امروز</span>
            <span class="val" style="color: var(--accent);"><span data-summary-total>{{ $firstService->price_discounted_label ?? '—' }}</span></span>
          </div>
        @else
          <div class="summary-row">
            <span>
              بیعانهٔ رزرو نوبت
              <span class="summary-label-sub">مبلغ قابل پرداخت آنلاین برای قطعی‌کردن نوبت</span>
            </span>
            <span class="val"><span data-summary-discounted>{{ $firstService->deposit_label ?? '—' }}</span></span>
          </div>
          <div class="summary-row">
            <span>
              هزینهٔ نهایی خدمت
              <span class="summary-label-sub">بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود</span>
            </span>
            <span class="val text-muted" style="font-weight: 600;">در پذیرش محاسبه می‌شود</span>
          </div>
          <div class="summary-row total">
            <span>بیعانهٔ قابل پرداخت امروز</span>
            <span class="val" style="color: var(--accent);"><span data-summary-total>{{ $firstService->deposit_label ?? '—' }}</span></span>
          </div>
          <div class="small text-muted mt-2">
            هزینهٔ نهایی بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود.
          </div>
        @endif
      </div>

      <div class="callout callout-info mb-3">
        <span class="callout-icon" aria-hidden="true">🔐</span>
        <div>
          <div class="callout-title">پرداخت امن از طریق درگاه بانکی (زرین‌پال)</div>
          برای این پرداخت یک کلید یکتا (<span dir="ltr">idempotency_key</span>) ساخته می‌شود؛ اگر پس از بازگشت از درگاه دوباره دکمه پرداخت را بزنید،
          پرداخت شما دوبار ثبت نمی‌شود و نوبت نیز دوباره رزرو نمی‌گردد.
        </div>
      </div>

      <div class="field">
        <label class="check-row" for="bookingTerms">
          <input type="checkbox" id="bookingTerms" name="terms" value="1" required>
          <span>
            @if($allowCancellation)
              <strong>قوانین لغو نوبت</strong> (لغو رایگان تا ۲۴ ساعت قبل از نوبت و استرداد کامل مبلغ) و همچنین صحت اطلاعات ایمنی و بیمه‌ای را
              بررسی کردم و می‌پذیرم.
            @else
              <strong>قوانین کلینیک</strong> (لغو نوبت تنها از طریق تماس با پذیرش کلینیک انجام می‌شود) و همچنین صحت اطلاعات ایمنی و بیمه‌ای را بررسی کردم و می‌پذیرم.
            @endif
          </span>
        </label>
      </div>

      <div class="wizard-nav">
        <button type="button" class="btn-p btn-p-soft" data-wizard-prev>→ مرحله قبل</button>
        <button type="submit" class="btn-p btn-p-accent">
          🔒 انتقال به درگاه پرداخت و قطعی‌کردن نوبت
        </button>
      </div>
    </section>
  </form>
  @endif
@endsection

@push('scripts')
  <script>
    (function () {
      var form = document.getElementById('bookingWizardForm');
      if (! form) return;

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

      // Real clinic rule: referral prescription is mandatory ONLY when the patient
      // selects insurance.
      var insuranceSelect = form.querySelector('[data-insurance-select]');
      var referralCode = form.querySelector('[data-referral-code]');
      var referralFile = form.querySelector('[data-referral-file]');
      var referralError = form.querySelector('[data-referral-required]');

      if (insuranceSelect) {
        insuranceSelect.addEventListener('change', function () {
          if (referralError) referralError.hidden = true;
        });
      }

      // Rapid double-click / double-submit protection: lock the submit button as
      // soon as a real submit starts (the preview action="#" is left untouched).
      form.addEventListener('submit', function (e) {
        var action = form.getAttribute('action');
        if (! action || action === '#') return;

        if (insuranceSelect && (insuranceSelect.value || '') !== '') {
          var hasCode = referralCode && referralCode.value.trim() !== '';
          var hasFile = referralFile && referralFile.files && referralFile.files.length > 0;

          if (! hasCode && ! hasFile) {
            e.preventDefault();
            if (referralError) referralError.hidden = false;
            if (referralCode) referralCode.focus();
            return;
          }
        }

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

      window.addEventListener('pageshow', function (e) {
        if (e.persisted) resetButtons();
      });
    })();
  </script>
@endpush
