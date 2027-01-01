{{--
  TABAN Admin Sidebar — accessible collapsible groups
  ------------------------------------------------------------------
  Every link resolves via route('admin.*'); there are no dead "#" links.
  Links whose permission the signed-in staff member does not hold are
  hidden, mirroring the staff.permission middleware on the same routes.
  Collapsible groups use <details> with the sidebar-group class, matching the
  admin.css / admin.js drawer (focus trap, Escape, inert main).
  The three newest modules (calendar, discounts, reports) are wrapped in
  Route::has() so this sidebar never throws if a module is not installed.
--}}
@php
  $currentRoute = Route::currentRouteName() ?? '';
  $isActive = fn (string $prefix) => str_starts_with($currentRoute, $prefix) ? 'active' : '';
  $isAppointmentsActive = str_starts_with($currentRoute, 'admin.appointments')
      && ! str_starts_with($currentRoute, 'admin.appointments.calendar');
  $groupOpen = function (array $prefixes) use ($currentRoute): bool {
      foreach ($prefixes as $prefix) {
          if (str_starts_with($currentRoute, $prefix)) {
              return true;
          }
      }

      return false;
  };

  $staffUser = auth('staff')->user();

  $can = function (string ...$permissions) use ($staffUser): bool {
      if (! $staffUser || ! method_exists($staffUser, 'hasPermission')) {
          return false;
      }

      foreach ($permissions as $permission) {
          if ($staffUser->hasPermission($permission)) {
              return true;
          }
      }

      return false;
  };

  // New modules built in parallel packages — only shown when the route exists.
  $showCalendar = Route::has('admin.appointments.calendar') && $can('appointments.view');
  $showDiscounts = Route::has('admin.discounts.index') && $can('settings.manage', 'services.manage', 'payments.view');
  $showReports = Route::has('admin.reports.index') && $can('payments.view', 'appointments.view');

  // Super Admin only: managers management + role-permission matrix.
  $showSuperAdminRoles = Route::has('admin.roles.index')
      && $staffUser
      && method_exists($staffUser, 'hasRole')
      && $staffUser->hasRole('admin');

  $hasOperations = $can('appointments.view', 'patients.view', 'imaging_results.view', 'imaging_results.upload', 'imaging_results.publish', 'forms.manage');
  $hasResources = $can('services.manage', 'doctors.manage', 'devices.manage', 'schedules.manage', 'branches.manage');
  $hasFinance = $can('payments.view', 'payments.record', 'refunds.manage', 'insurances.manage') || $showDiscounts || $showReports;
  $hasContent = $can('content.manage');
  $hasSystem = $can('staff.manage', 'roles.manage', 'notifications.manage', 'integrations.manage', 'audit_logs.view', 'settings.manage') || $showSuperAdminRoles;
@endphp

<aside id="admin-sidebar" class="admin-sidebar" aria-label="منوی مدیریت تابان" tabindex="-1">
  <button class="btn btn-taban-soft sidebar-close d-lg-none" type="button" data-sidebar-close aria-label="بستن منو">×</button>

  <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
    <img src="{{ asset('frontend/assets/img/logo.png') }}" alt="لوگوی تابان">
    <div>
      <div class="sidebar-brand-title">پنل مدیریت تابان</div>
      <div class="sidebar-brand-sub">مرکز تصویربرداری پزشکی</div>
    </div>
  </a>

  <nav class="sidebar-nav" aria-label="بخش‌های پنل مدیریت">
    {{-- اصلی --}}
    <div class="nav-group-label">نمای کلی</div>
    <a href="{{ route('admin.dashboard') }}"
       class="sidebar-link {{ $currentRoute === 'admin.dashboard' ? 'active' : '' }}"
       @if($currentRoute === 'admin.dashboard') aria-current="page" @endif>
      <span class="sidebar-link-main">
        <span class="sidebar-link-icon" aria-hidden="true">📊</span>
        <span>داشبورد</span>
      </span>
      <span class="sidebar-link-dot"></span>
    </a>

    {{-- عملیات روزمره کلینیک --}}
    @if($hasOperations)
      <details class="sidebar-group" @if($groupOpen(['admin.appointments', 'admin.patients', 'admin.medical-records', 'admin.forms'])) open @endif>
        <summary class="nav-group-label">عملیات روزمره</summary>

        @if($can('appointments.view'))
          <a href="{{ route('admin.appointments.index') }}"
             class="sidebar-link {{ $isAppointmentsActive ? 'active' : '' }}"
             @if($isAppointmentsActive) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">📅</span>
              <span>نوبت‌ها و صف پذیرش</span>
            </span>
            @isset($awaitingCallCount)
              @if($awaitingCallCount > 0)
                <span class="sidebar-badge">{{ $awaitingCallCount }}</span>
              @endif
            @endisset
          </a>
        @endif

        @if($showCalendar)
          <a href="{{ route('admin.appointments.calendar') }}"
             class="sidebar-link {{ $isActive('admin.appointments.calendar') }}"
             @if($isActive('admin.appointments.calendar')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🗓️</span>
              <span>تقویم صف نوبت‌ها</span>
            </span>
          </a>
        @endif

        @if($can('patients.view'))
          <a href="{{ route('admin.patients.index') }}"
             class="sidebar-link {{ $isActive('admin.patients') }}"
             @if($isActive('admin.patients')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🧑‍⚕️</span>
              <span>بیماران و بیمه‌ها</span>
            </span>
          </a>
        @endif

        @if($can('imaging_results.view', 'imaging_results.upload', 'imaging_results.publish'))
          <a href="{{ route('admin.medical-records.index') }}"
             class="sidebar-link {{ $isActive('admin.medical-records') }}"
             @if($isActive('admin.medical-records')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🩻</span>
              <span>جواب‌ها و پرونده پزشکی</span>
            </span>
          </a>
        @endif

        @if($can('forms.manage'))
          <a href="{{ route('admin.forms.index') }}"
             class="sidebar-link {{ $isActive('admin.forms') }}"
             @if($isActive('admin.forms')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">📝</span>
              <span>فرم‌های پیش‌نیاز نوبت</span>
            </span>
          </a>
        @endif
      </details>
    @endif

    {{-- ساختار و منابع کلینیک --}}
    @if($hasResources)
      <details class="sidebar-group" @if($groupOpen(['admin.services', 'admin.doctors', 'admin.devices', 'admin.schedules', 'admin.branches'])) open @endif>
        <summary class="nav-group-label">خدمات و منابع</summary>

        @if($can('services.manage'))
          <a href="{{ route('admin.services.index') }}"
             class="sidebar-link {{ $isActive('admin.services') }}"
             @if($isActive('admin.services')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🩺</span>
              <span>دسته‌ها و خدمات</span>
            </span>
          </a>
        @endif

        @if($can('doctors.manage'))
          <a href="{{ route('admin.doctors.index') }}"
             class="sidebar-link {{ $isActive('admin.doctors') }}"
             @if($isActive('admin.doctors')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">👨‍⚕️</span>
              <span>پزشکان</span>
            </span>
          </a>
        @endif

        @if($can('devices.manage'))
          <a href="{{ route('admin.devices.index') }}"
             class="sidebar-link {{ $isActive('admin.devices') }}"
             @if($isActive('admin.devices')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">⚙️</span>
              <span>دستگاه‌ها و نگهداری</span>
            </span>
          </a>
        @endif

        @if($can('schedules.manage'))
          <a href="{{ route('admin.schedules.index') }}"
             class="sidebar-link {{ $isActive('admin.schedules') }}"
             @if($isActive('admin.schedules')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🕒</span>
              <span>ساعات کاری و استثناها</span>
            </span>
          </a>
        @endif

        @if($can('branches.manage'))
          <a href="{{ route('admin.branches.index') }}"
             class="sidebar-link {{ $isActive('admin.branches') }}"
             @if($isActive('admin.branches')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🏢</span>
              <span>شعبه‌ها</span>
            </span>
          </a>
        @endif
      </details>
    @endif

    {{-- مالی و بیمه --}}
    @if($hasFinance)
      <details class="sidebar-group" @if($groupOpen(['admin.payments', 'admin.discounts', 'admin.reports', 'admin.insurances', 'admin.cancellation-policies'])) open @endif>
        <summary class="nav-group-label">مالی و بیمه</summary>

        @if($can('payments.view', 'payments.record', 'refunds.manage'))
          <a href="{{ route('admin.payments.index') }}"
             class="sidebar-link {{ $isActive('admin.payments') }}"
             @if($isActive('admin.payments')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">💳</span>
              <span>پرداخت‌ها و استرداد</span>
            </span>
          </a>
        @endif

        @if($showReports)
          <a href="{{ route('admin.reports.index') }}"
             class="sidebar-link {{ $isActive('admin.reports') }}"
             @if($isActive('admin.reports')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">📈</span>
              <span>گزارش‌ها و آمار مالی</span>
            </span>
          </a>
        @endif

        @if($showDiscounts)
          <a href="{{ route('admin.discounts.index') }}"
             class="sidebar-link {{ $isActive('admin.discounts') }}"
             @if($isActive('admin.discounts')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🏷️</span>
              <span>کدها و قوانین تخفیف</span>
            </span>
          </a>
        @endif

        @if($can('insurances.manage'))
          <a href="{{ route('admin.insurances.index') }}"
             class="sidebar-link {{ $isActive('admin.insurances') }}"
             @if($isActive('admin.insurances')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🛡️</span>
              <span>شرکت‌های بیمه</span>
            </span>
          </a>
        @endif

        @if($can('schedules.manage'))
          <a href="{{ route('admin.cancellation-policies.index') }}"
             class="sidebar-link {{ $isActive('admin.cancellation-policies') }}"
             @if($isActive('admin.cancellation-policies')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">↩️</span>
              <span>قوانین لغو نوبت</span>
            </span>
          </a>
        @endif
      </details>
    @endif

    {{-- محتوا --}}
    @if($hasContent)
      <details class="sidebar-group" @if($groupOpen(['admin.posts', 'admin.contact-messages'])) open @endif>
        <summary class="nav-group-label">محتوای سایت</summary>

        <a href="{{ route('admin.posts.index') }}"
           class="sidebar-link {{ $isActive('admin.posts') }}"
           @if($isActive('admin.posts')) aria-current="page" @endif>
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon" aria-hidden="true">📰</span>
            <span>مقالات وبلاگ</span>
          </span>
        </a>

        <a href="{{ route('admin.contact-messages.index') }}"
           class="sidebar-link {{ $isActive('admin.contact-messages') }}"
           @if($isActive('admin.contact-messages')) aria-current="page" @endif>
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon" aria-hidden="true">✉️</span>
            <span>پیام‌های تماس</span>
          </span>
        </a>
      </details>
    @endif

    {{-- سیستم و امنیت --}}
    @if($hasSystem)
      <details class="sidebar-group" @if($groupOpen(['admin.staff', 'admin.roles', 'admin.notifications', 'admin.integrations', 'admin.audit-logs', 'admin.settings'])) open @endif>
        <summary class="nav-group-label">سیستم و امنیت</summary>

        @if($can('staff.manage', 'roles.manage'))
          <a href="{{ route('admin.staff.index') }}"
             class="sidebar-link {{ $isActive('admin.staff') }}"
             @if($isActive('admin.staff')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🔐</span>
              <span>پرسنل، نقش‌ها و مجوزها</span>
            </span>
          </a>
        @endif

        @if($showSuperAdminRoles)
          <a href="{{ route('admin.roles.index') }}"
             class="sidebar-link {{ $isActive('admin.roles') }}"
             @if($isActive('admin.roles')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">👑</span>
              <span>مدیران کل و سطح دسترسی</span>
            </span>
          </a>
        @endif

        @if($can('notifications.manage'))
          <a href="{{ route('admin.notifications.index') }}"
             class="sidebar-link {{ $isActive('admin.notifications') }}"
             @if($isActive('admin.notifications')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">📲</span>
              <span>پیامک و نوتیفیکیشن</span>
            </span>
          </a>
        @endif

        @if($can('integrations.manage'))
          <a href="{{ route('admin.integrations.index') }}"
             class="sidebar-link {{ $isActive('admin.integrations') }}"
             @if($isActive('admin.integrations')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🔌</span>
              <span>اتصال‌های خارجی (PACS/SMS)</span>
            </span>
          </a>
        @endif

        @if($can('audit_logs.view'))
          <a href="{{ route('admin.audit-logs.index') }}"
             class="sidebar-link {{ $isActive('admin.audit-logs') }}"
             @if($isActive('admin.audit-logs')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">🧾</span>
              <span>لاگ حسابرسی (Audit)</span>
            </span>
          </a>
        @endif

        @if($can('settings.manage'))
          <a href="{{ route('admin.settings.index') }}"
             class="sidebar-link {{ $isActive('admin.settings') }}"
             @if($isActive('admin.settings')) aria-current="page" @endif>
            <span class="sidebar-link-main">
              <span class="sidebar-link-icon" aria-hidden="true">⚡</span>
              <span>تنظیمات کلینیک</span>
            </span>
          </a>
        @endif
      </details>
    @endif
  </nav>

  <div class="sidebar-footer">
    <a href="{{ url('/frontend/taban-home/index.html') }}" target="_blank" rel="noopener" class="btn btn-taban-soft w-100 btn-sm">
      مشاهده سایت اصلی ↗
    </a>
  </div>
</aside>
