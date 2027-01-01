{{--
  TABAN Patient Navigation
  ------------------------------------------------------------------
  • Desktop (>= 992px): sticky sidebar on the inline-start (right in RTL)
  • Mobile (< 992px): the same sidebar becomes an off-canvas drawer,
    plus a fixed bottom navigation bar for the 5 primary destinations.
  Route names used (all guarded with Route::has so the views render
  before routes/controllers exist):
    patient.dashboard, patient.appointments.index, patient.appointments.create,
    patient.records.index, patient.payments.index, patient.profile.index
--}}
@php
  $currentRoute = Route::currentRouteName() ?? '';
  $isActive = fn (string $prefix) => str_starts_with($currentRoute, $prefix) ? 'is-active' : '';
  $patientUnreadRecords = $unreadRecordsCount ?? null;
  $patientUpcomingCount = $upcomingCount ?? null;
  // Real clinic rule: no 20% discount promo when prices/discounts are hidden.
  $navShowDiscount = \App\Support\ClinicSettings::showServicePrices() && ! \App\Support\ClinicSettings::isDepositOnly();
@endphp

<aside id="patientSidebar" class="patient-sidebar" aria-label="منوی پنل کاربری تابان">
  <div class="sidebar-head">
    <a href="{{ Route::has('patient.dashboard') ? route('patient.dashboard') : '#' }}" class="sidebar-brand">
      <span class="brand-mark" aria-hidden="true">
        <img src="{{ asset('frontend/assets/img/logo.png') }}" alt="">
      </span>
      <span>
        <span class="sidebar-brand-title">پنل کاربری تابان</span>
        <span class="sidebar-brand-sub">مرکز تصویربرداری پزشکی</span>
      </span>
    </a>
    <button type="button" class="icon-btn d-lg-none" data-drawer-close aria-label="بستن منو">✕</button>
  </div>

  <nav class="sidebar-nav" aria-label="ناوبری اصلی">
    <div class="nav-group-label">خانه</div>
    <a href="{{ Route::has('patient.dashboard') ? route('patient.dashboard') : '#' }}"
       class="side-link {{ $currentRoute === 'patient.dashboard' ? 'is-active' : '' }}"
       @if($currentRoute === 'patient.dashboard') aria-current="page" @endif>
      <span class="side-link-main">
        <span class="side-link-icon" aria-hidden="true">🏠</span>
        <span>داشبورد</span>
      </span>
      <span class="side-link-dot"></span>
    </a>

    <div class="nav-group-label">نوبت‌ها</div>
    <a href="{{ Route::has('patient.appointments.index') ? route('patient.appointments.index') : '#' }}"
       class="side-link {{ $isActive('patient.appointments.index') }}"
       @if($isActive('patient.appointments.index')) aria-current="page" @endif>
      <span class="side-link-main">
        <span class="side-link-icon" aria-hidden="true">📅</span>
        <span>نوبت‌های من</span>
      </span>
      @if($patientUpcomingCount)
        <span class="side-badge">{{ $patientUpcomingCount }}</span>
      @else
        <span class="side-link-dot"></span>
      @endif
    </a>

    <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
       class="side-link {{ $isActive('patient.appointments.create') }}"
       @if($isActive('patient.appointments.create')) aria-current="page" @endif>
      <span class="side-link-main">
        <span class="side-link-icon" aria-hidden="true">✨</span>
        <span>رزرو نوبت آنلاین</span>
      </span>
      @if($navShowDiscount)
        <span class="side-badge">۲۰٪ تخفیف</span>
      @else
        <span class="side-link-dot"></span>
      @endif
    </a>

    <div class="nav-group-label">پرونده و مالی</div>
    <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}"
       class="side-link {{ $isActive('patient.records.index') }}"
       @if($isActive('patient.records.index')) aria-current="page" @endif>
      <span class="side-link-main">
        <span class="side-link-icon" aria-hidden="true">🩻</span>
        <span>جواب‌های تصویربرداری</span>
      </span>
      @if($patientUnreadRecords)
        <span class="side-badge side-badge-new">{{ $patientUnreadRecords }} جدید</span>
      @else
        <span class="side-link-dot"></span>
      @endif
    </a>

    <a href="{{ Route::has('patient.payments.index') ? route('patient.payments.index') : '#' }}"
       class="side-link {{ $isActive('patient.payments.index') }}"
       @if($isActive('patient.payments.index')) aria-current="page" @endif>
      <span class="side-link-main">
        <span class="side-link-icon" aria-hidden="true">💳</span>
        <span>پرداخت‌ها و استرداد</span>
      </span>
      <span class="side-link-dot"></span>
    </a>

    <div class="nav-group-label">حساب من</div>
    <a href="{{ Route::has('patient.profile.index') ? route('patient.profile.index') : '#' }}"
       class="side-link {{ $isActive('patient.profile.index') }}"
       @if($isActive('patient.profile.index')) aria-current="page" @endif>
      <span class="side-link-main">
        <span class="side-link-icon" aria-hidden="true">👤</span>
        <span>اطلاعات من و بیمه‌ها</span>
      </span>
      <span class="side-link-dot"></span>
    </a>
  </nav>

  {{-- Online booking promo (only when the clinic shows prices/discounts) --}}
  @if($navShowDiscount)
    <div class="sidebar-promo">
      <div class="sidebar-promo-title">۲۰٪ تخفیف رزرو آنلاین</div>
      <div class="sidebar-promo-text">نوبت‌تان را آنلاین رزرو کنید و هزینه خدمت را با تخفیف ویژه پرداخت کنید.</div>
      <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
         class="btn-p btn-p-sm btn-p-white w-100">رزرو نوبت آنلاین</a>
    </div>
  @else
    <div class="sidebar-promo">
      <div class="sidebar-promo-title">رزرو آنلاین نوبت</div>
      <div class="sidebar-promo-text">نوبت‌تان را آنلاین رزرو کنید؛ پرداخت آنلاین به‌صورت بیعانهٔ رزرو نوبت است.</div>
      <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
         class="btn-p btn-p-sm btn-p-white w-100">رزرو نوبت آنلاین</a>
    </div>
  @endif

  {{-- Reception contact (same number as public/frontend/taban-contact) --}}
  <div class="sidebar-help">
    <div class="sidebar-help-title">سؤالی دارید؟</div>
    <div class="sidebar-help-text">
      برای هماهنگی یا سؤال درباره آمادگی اسکن با پذیرش تماس بگیرید:
      <a href="tel:+981133032510" dir="ltr">۰۱۱۳۳۰۳۲۵۱۰</a>
    </div>
  </div>

  <div class="sidebar-footer">
    <a href="{{ url('/frontend/taban-home/index.html') }}" target="_blank" rel="noopener" class="btn-p btn-p-sm btn-p-soft w-100">
      مشاهده سایت تابان ↗
    </a>
    @if(Route::has('patient.logout'))
      <form action="{{ route('patient.logout') }}" method="POST" class="w-100">
        @csrf
        <button type="submit" class="btn-p btn-p-sm btn-p-ghost w-100">خروج از حساب</button>
      </form>
    @endif
  </div>
</aside>

{{-- Backdrop for mobile drawer --}}
<div class="patient-backdrop" data-drawer-backdrop aria-hidden="true"></div>

{{-- Mobile bottom navigation (5 primary destinations) --}}
<nav class="patient-bottom-nav" aria-label="ناوبری سریع">
  <a href="{{ Route::has('patient.dashboard') ? route('patient.dashboard') : '#' }}"
     class="bottom-nav-item {{ $currentRoute === 'patient.dashboard' ? 'is-active' : '' }}"
     @if($currentRoute === 'patient.dashboard') aria-current="page" @endif>
    <span class="bn-icon" aria-hidden="true">🏠</span>
    <span>داشبورد</span>
  </a>

  <a href="{{ Route::has('patient.appointments.index') ? route('patient.appointments.index') : '#' }}"
     class="bottom-nav-item {{ $isActive('patient.appointments.index') }}"
     @if($isActive('patient.appointments.index')) aria-current="page" @endif>
    <span class="bn-icon" aria-hidden="true">📅</span>
    <span>نوبت‌ها</span>
  </a>

  <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
     class="bottom-nav-item bottom-nav-cta {{ $isActive('patient.appointments.create') }}"
     aria-label="{{ $navShowDiscount ? 'رزرو نوبت آنلاین با ۲۰ درصد تخفیف' : 'رزرو نوبت آنلاین' }}"
     @if($isActive('patient.appointments.create')) aria-current="page" @endif>
    <span class="bn-icon" aria-hidden="true">＋</span>
    <span>رزرو</span>
  </a>

  <a href="{{ Route::has('patient.records.index') ? route('patient.records.index') : '#' }}"
     class="bottom-nav-item {{ $isActive('patient.records.index') }}"
     @if($isActive('patient.records.index')) aria-current="page" @endif>
    <span class="bn-icon" aria-hidden="true">🩻</span>
    <span>جواب‌ها</span>
  </a>

  <a href="{{ Route::has('patient.payments.index') ? route('patient.payments.index') : '#' }}"
     class="bottom-nav-item {{ $isActive('patient.payments.index') }}"
     @if($isActive('patient.payments.index')) aria-current="page" @endif>
    <span class="bn-icon" aria-hidden="true">💳</span>
    <span>پرداخت‌ها</span>
  </a>
</nav>
