<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'پنل مدیریت') | مرکز تصویربرداری پزشکی تابان</title>

  {{-- Reuse existing TABAN Bootstrap RTL + custom Admin CSS --}}
  <link rel="stylesheet" href="{{ asset('frontend/assets/bootstrap/bootstrap.rtl.min.css') }}">
  <link rel="stylesheet" href="{{ asset('admin/css/admin.css') }}">
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
  @stack('styles')
</head>
<body class="taban-admin">
  <a class="admin-skip" href="#admin-content">رفتن به محتوای اصلی</a>
  <div class="admin-shell">
    {{-- Sidebar --}}
    @include('admin.partials.sidebar')
    <div class="sidebar-backdrop" data-sidebar-backdrop></div>

    {{-- Main Column --}}
    <div class="admin-main">
      {{-- Topbar --}}
      @include('admin.partials.topbar')

      {{-- Page Body --}}
      <main class="admin-content" id="admin-content" tabindex="-1">
        {{-- Optional breadcrumb hook (pages may define a 'breadcrumb' section) --}}
        @hasSection('breadcrumb')
          <nav class="admin-breadcrumb" aria-label="مسیر صفحه">
            @yield('breadcrumb')
          </nav>
        @endif

        {{-- Optional Page Header --}}
        @hasSection('page_title')
          <div class="page-header">
            <div>
              <h1 class="page-title">@yield('page_title')</h1>
              @hasSection('page_subtitle')
                <p class="page-subtitle">@yield('page_subtitle')</p>
              @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
              @yield('page_actions')
            </div>
          </div>
        @endif

        {{-- Flash & Validation Alerts --}}
        @include('admin.partials.alerts')

        {{-- Dynamic Page Content --}}
        @yield('content')
      </main>

      <footer class="admin-footer">
        <span>مرکز تصویربرداری پزشکی تابان — پنل مدیریت یکپارچه</span>
        <span>امروز: {{ function_exists('verta') ? verta()->format('l j F Y') : now()->format('Y-m-d') }}</span>
      </footer>
    </div>
  </div>

  @stack('modals')

  {{-- Offline Jalali date picker (available on every admin page) + TABAN admin helper --}}
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
  <script src="{{ asset('admin/js/admin.js') }}"></script>
  @stack('scripts')
</body>
</html>
