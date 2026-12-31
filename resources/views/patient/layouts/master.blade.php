<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <meta name="theme-color" content="#541e32">
  <meta name="robots" content="noindex, nofollow">
  <title>@yield('title', 'پنل کاربری') | مرکز تصویربرداری پزشکی تابان</title>

  {{-- Reuse existing TABAN Bootstrap RTL + patient panel CSS --}}
  <link rel="stylesheet" href="{{ asset('frontend/assets/bootstrap/bootstrap.rtl.min.css') }}">
  <link rel="stylesheet" href="{{ asset('patient/css/patient.css') }}">
  @stack('styles')
</head>
<body class="taban-patient">
  <a class="skip-link" href="#main-content">رفتن به محتوای اصلی</a>

  <div class="patient-shell">
    {{-- Desktop sidebar + mobile off-canvas drawer + mobile bottom nav --}}
    @include('patient.partials.nav')

    <div class="patient-main">
      {{-- Sticky top header --}}
      @include('patient.partials.header')

      <main id="main-content" class="patient-content" tabindex="-1">
        @hasSection('page_title')
          <div class="page-head">
            <div>
              <h1 class="page-title">@yield('page_title')</h1>
              @hasSection('page_subtitle')
                <p class="page-subtitle">@yield('page_subtitle')</p>
              @endif
            </div>
            @hasSection('page_actions')
              <div class="page-actions">
                @yield('page_actions')
              </div>
            @endif
          </div>
        @endif

        {{-- Flash & validation alerts --}}
        @include('patient.partials.alerts')

        {{-- Page content --}}
        @yield('content')
      </main>

      <footer class="patient-footer">
        <span>مرکز تصویربرداری پزشکی تابان — پنل کاربری بیماران</span>
        <span>
          امروز:
          {{ function_exists('verta') ? verta()->format('l j F Y') : now()->format('Y-m-d') }}
        </span>
      </footer>
    </div>
  </div>

  {{-- Page-specific modals (e.g. cancel confirmation) --}}
  @stack('modals')

  <script src="{{ asset('patient/js/patient.js') }}"></script>
  @stack('scripts')
</body>
</html>
