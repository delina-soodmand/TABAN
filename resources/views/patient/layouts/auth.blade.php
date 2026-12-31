<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#541e32">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title', 'ورود به پنل بیمار') | مرکز تصویربرداری پزشکی تابان</title>

  <link rel="stylesheet" href="{{ asset('frontend/assets/bootstrap/bootstrap.rtl.min.css') }}">
  <link rel="stylesheet" href="{{ asset('patient/css/patient.css') }}">
  @stack('styles')
</head>
<body class="taban-patient">
  <a class="skip-link" href="#auth-content">رفتن به محتوای اصلی</a>

  <main id="auth-content" class="patient-content" tabindex="-1" style="max-width: 480px; margin: 0 auto; padding: 32px 16px 48px;">
    <div class="d-flex align-items-center gap-2 mb-4">
      <span class="brand-mark" aria-hidden="true">
        <img src="{{ asset('frontend/assets/img/logo.png') }}" alt="">
      </span>
      <div>
        <div class="fw-bold">پنل کاربری تابان</div>
        <div class="small text-muted">مرکز تصویربرداری پزشکی تابان — ساری</div>
      </div>
    </div>

    @include('patient.partials.alerts')

    @yield('content')

    <div class="small text-muted mt-4" style="line-height: 1.9;">
      🔒 ورود به پنل بیماران فقط با شماره موبایل ثبت‌شده در پرونده کلینیک و رمز یک‌بارمصرف (OTP) انجام می‌شود.
      <br>
      برای هماهنگی یا سؤال درباره پرونده با پذیرش تماس بگیرید:
      <a href="tel:+981133032510" dir="ltr">۰۱۱۳۳۰۳۲۵۱۰</a>
    </div>
  </main>
</body>
</html>
