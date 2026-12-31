@php
  $patientUser = auth('patient')->user() ?? (object) [
    'first_name' => 'مریم',
    'last_name' => 'رضایی',
    'phone' => '0912•••4321',
    'patient_code' => 'TB-10427',
  ];
  $patientName = trim(($patientUser->first_name ?? '') . ' ' . ($patientUser->last_name ?? ''));
  $patientName = $patientName !== '' ? $patientName : 'بیمار گرامی';
  $patientInitial = mb_substr($patientName, 0, 1);
  $todayLabel = function_exists('verta') ? verta()->format('l j F Y') : now()->format('Y-m-d');
@endphp

<header class="patient-header">
  <div class="patient-header-start">
    {{-- Mobile drawer toggle --}}
    <button type="button"
            class="icon-btn d-lg-none"
            data-drawer-toggle
            aria-label="باز کردن منو"
            aria-controls="patientSidebar"
            aria-expanded="false">
      ☰
    </button>

    {{-- Mobile brand --}}
    <a href="{{ Route::has('patient.dashboard') ? route('patient.dashboard') : '#' }}" class="patient-header-brand d-lg-none">
      <span class="brand-mark" aria-hidden="true">
        <img src="{{ asset('frontend/assets/img/logo.png') }}" alt="">
      </span>
      <span class="patient-header-brand-copy">
        <span class="patient-header-brand-title">پنل کاربری تابان</span>
        <span class="patient-header-brand-sub">مرکز تصویربرداری پزشکی</span>
      </span>
    </a>

    {{-- Desktop greeting --}}
    <div class="patient-header-greeting d-none d-lg-flex">
      <span class="greeting-title">سلام، {{ $patientName }} 👋</span>
      <span class="greeting-sub">{{ $todayLabel }} · به پنل کاربری تابان خوش آمدید</span>
    </div>
  </div>

  <div class="patient-header-actions">
    <a href="tel:+981133032510" class="header-help" title="تماس با پذیرش تابان">
      <span aria-hidden="true">☎</span>
      <span class="d-none d-sm-inline">پذیرش: ۰۱۱۳۳۰۳۲۵۱۰</span>
      <span class="d-sm-none">پذیرش</span>
    </a>

    <a href="{{ Route::has('patient.profile.index') ? route('patient.profile.index') : '#' }}"
       class="patient-avatar-link"
       aria-label="پروفایل کاربری {{ $patientName }}"
       title="پروفایل کاربری">
      <span class="patient-avatar" aria-hidden="true">{{ $patientInitial }}</span>
    </a>

    @if(Route::has('patient.logout'))
      <form action="{{ route('patient.logout') }}" method="POST" class="d-none d-lg-block">
        @csrf
        <button type="submit" class="btn-p btn-p-sm btn-p-soft">خروج</button>
      </form>
    @endif
  </div>
</header>
