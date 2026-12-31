{{--
  صفحه ورود پرسنل به پنل مدیران تابان
  ------------------------------------------------------------------
  این صفحه از همان دارایی‌های موجود پنل استفاده می‌کند و فایل جدیدی
  برای استایل یا اسکریپت اضافه نمی‌کند:

  public/frontend/assets/bootstrap/bootstrap.rtl.min.css
  public/admin/css/admin.css
  public/frontend/assets/font/vazirmatn.woff2
  public/frontend/assets/img/logo.png

  توکن‌های رنگی استفاده‌شده (تعریف‌شده در فایل استایل پنل):
  #222622 #20251f #e7ece4 #f4f5f2 #541e32 #763950

  نام فیلدها دقیقاً مطابق کنترلر ورود پرسنل است:
  login
  password
  remember
--}}
<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>ورود به پنل مدیریت | مرکز تصویربرداری پزشکی تابان</title>

  <link rel="stylesheet" href="{{ asset('frontend/assets/bootstrap/bootstrap.rtl.min.css') }}">
  <link rel="stylesheet" href="{{ asset('admin/css/admin.css') }}">

  <style>
    body.taban-admin.login-page {
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 24px 16px;
      background:
        radial-gradient(1100px 520px at 85% -10%, var(--sage) 0%, rgba(231, 236, 228, 0) 60%),
        radial-gradient(900px 460px at 0% 110%, var(--accent-soft) 0%, rgba(245, 236, 239, 0) 55%),
        var(--soft);
    }

    .login-shell {
      width: 100%;
      max-width: 440px;
    }

    .login-card {
      background: var(--white);
      border: 1px solid var(--line);
      border-radius: var(--radius-md);
      box-shadow: 0 18px 48px rgba(34, 38, 34, 0.08);
      padding: 30px 26px 24px;
      position: relative;
      overflow: hidden;
    }

    .login-card::before {
      content: "";
      position: absolute;
      inset-block-start: 0;
      inset-inline: 0;
      height: 5px;
      background: linear-gradient(90deg, var(--accent), var(--focus));
    }

    .login-brand {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 20px;
    }

    .login-brand img {
      width: 46px;
      height: 46px;
      object-fit: contain;
      border-radius: 14px;
      background: var(--sage);
      padding: 5px;
      border: 1px solid var(--line);
    }

    .login-brand-title {
      font-size: 16px;
      font-weight: 800;
      color: var(--ink);
      line-height: 1.3;
    }

    .login-brand-sub {
      font-size: 12px;
      color: var(--muted);
    }

    .login-title {
      font-size: 20px;
      font-weight: 800;
      color: var(--ink);
      margin: 0 0 6px;
    }

    .login-subtitle {
      font-size: 13px;
      color: var(--muted);
      margin: 0 0 20px;
      line-height: 1.9;
    }

    .login-form .form-label {
      font-size: 12.5px;
      font-weight: 700;
      color: var(--secondary);
      margin-bottom: 6px;
    }

    .login-form .form-control {
      padding: 10px 14px;
      border-radius: 12px;
      border-color: var(--line-strong);
      background: var(--white);
    }

    .login-form .form-control:focus {
      border-color: var(--focus);
      box-shadow: 0 0 0 0.2rem rgba(118, 57, 80, 0.14);
    }

    .login-options {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      margin: 14px 0 18px;
      font-size: 12.5px;
      color: var(--secondary);
    }

    .login-options .form-check-input:checked {
      background-color: var(--accent);
      border-color: var(--accent);
    }

    .login-submit {
      width: 100%;
      padding: 10px 18px;
      font-size: 14px;
    }

    .login-footnote {
      margin-top: 18px;
      padding-top: 14px;
      border-top: 1px solid var(--line);
      font-size: 11.5px;
      color: var(--muted);
      text-align: center;
      line-height: 1.9;
    }

    .login-footer {
      margin-top: 14px;
      text-align: center;
      font-size: 11.5px;
      color: var(--muted);
    }
  </style>
</head>
<body class="taban-admin login-page">

  <main class="login-shell">
    <div class="login-card">
      <div class="login-brand">
        <img src="{{ asset('frontend/assets/img/logo.png') }}" alt="لوگوی مرکز تصویربرداری پزشکی تابان">
        <div>
          <div class="login-brand-title">پنل مدیریت تابان</div>
          <div class="login-brand-sub">مرکز تصویربرداری پزشکی</div>
        </div>
      </div>

      <h1 class="login-title">ورود پرسنل</h1>
      <p class="login-subtitle">
        برای ورود به پنل مدیران، شماره موبایل یا ایمیل حساب پرسنلی خود را همراه با رمز عبور وارد کنید.
      </p>

      @include('admin.partials.alerts')

      <form method="POST" action="{{ route('admin.login.submit') }}" class="login-form" novalidate>
        @csrf

        <div class="mb-3">
          <label for="login" class="form-label">شماره موبایل یا ایمیل</label>
          <input type="text"
                 id="login"
                 name="login"
                 value="{{ old('login') }}"
                 class="form-control @error('login') is-invalid @enderror"
                 placeholder="شماره موبایل یا ایمیل حساب پرسنلی"
                 autocomplete="username"
                 dir="ltr"
                 autofocus
                 required>
          @error('login')
            <div class="invalid-feedback">{{ $message }}</div>
          @enderror
        </div>

        <div class="mb-1">
          <label for="password" class="form-label">رمز عبور</label>
          <input type="password"
                 id="password"
                 name="password"
                 class="form-control @error('password') is-invalid @enderror"
                 placeholder="رمز عبور را وارد کنید"
                 autocomplete="current-password"
                 dir="ltr"
                 required>
          @error('password')
            <div class="invalid-feedback">{{ $message }}</div>
          @enderror
        </div>

        <div class="login-options">
          <div class="form-check">
            <input class="form-check-input"
                   type="checkbox"
                   id="remember"
                   name="remember"
                   value="1"
                   @checked(old('remember'))>
            <label class="form-check-label" for="remember">مرا به خاطر بسپار</label>
          </div>
          <span>فقط برای پرسنل مجاز</span>
        </div>

        <button type="submit" class="btn btn-taban-primary login-submit">
          ورود به پنل مدیران
        </button>
      </form>

      <div class="login-footnote">
        اگر رمز عبور خود را فراموش کرده‌اید یا حسابتان غیرفعال است، از مدیر کل کلینیک بخواهید رمز عبور را برایتان بازنشانی کند.
      </div>
    </div>

    <div class="login-footer">
      مرکز تصویربرداری پزشکی تابان — پنل مدیریت یکپارچه
    </div>
  </main>

</body>
</html>
