{{--
  TABAN Admin Sidebar — Phase 1 Slice 2 (full replacement)
  ------------------------------------------------------------------
  Every link resolves via route('admin.*'); there are no dead "#" links.
  Links whose permission the signed-in staff member does not hold are
  hidden, mirroring the staff.permission middleware on the same routes.
  Role names come from RoleSeeder: admin, clinic_manager, receptionist,
  technician, doctor, accountant, content_editor (the "admin" role always
  passes StaffUser::hasPermission()).
--}}
@php
  $currentRoute = Route::currentRouteName() ?? '';
  $isActive = fn (string $prefix) => str_starts_with($currentRoute, $prefix) ? 'active' : '';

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
@endphp

<aside class="admin-sidebar" aria-label="منوی مدیریت تابان">
  <a href="{{ route('admin.dashboard') }}" class="sidebar-brand">
    <img src="{{ asset('frontend/assets/img/logo.png') }}" alt="لوگوی تابان">
    <div>
      <div class="sidebar-brand-title">پنل مدیریت تابان</div>
      <div class="sidebar-brand-sub">مرکز تصویربرداری پزشکی</div>
    </div>
  </a>

  <nav class="sidebar-nav">
    {{-- اصلی --}}
    <div class="nav-group-label">نمای کلی</div>
    <a href="{{ route('admin.dashboard') }}"
       class="sidebar-link {{ $currentRoute === 'admin.dashboard' ? 'active' : '' }}">
      <span class="sidebar-link-main">
        <span class="sidebar-link-icon">📊</span>
        <span>داشبورد</span>
      </span>
      <span class="sidebar-link-dot"></span>
    </a>

    {{-- عملیات روزمره کلینیک --}}
    <div class="nav-group-label">عملیات روزمره</div>

    @if($can('appointments.view'))
      <a href="{{ route('admin.appointments.index') }}"
         class="sidebar-link {{ $isActive('admin.appointments') }}">
        <span class="sidebar-link-main">
          <span class="sidebar-link-icon">📅</span>
          <span>نوبت‌ها و صف پذیرش</span>
        </span>
        @isset($awaitingCallCount)
          @if($awaitingCallCount > 0)
            <span class="sidebar-badge">{{ $awaitingCallCount }}</span>
          @endif
        @endisset
      </a>
    @endif

    @if($can('patients.view'))
      <a href="{{ route('admin.patients.index') }}"
         class="sidebar-link {{ $isActive('admin.patients') }}">
        <span class="sidebar-link-main">
          <span class="sidebar-link-icon">🧑‍⚕️</span>
          <span>بیماران و بیمه‌ها</span>
        </span>
      </a>
    @endif

    @if($can('imaging_results.view', 'imaging_results.upload', 'imaging_results.publish'))
      <a href="{{ route('admin.medical-records.index') }}"
         class="sidebar-link {{ $isActive('admin.medical-records') }}">
        <span class="sidebar-link-main">
          <span class="sidebar-link-icon">🩻</span>
          <span>جواب‌ها و پرونده پزشکی</span>
        </span>
      </a>
    @endif

    @if($can('forms.manage'))
      <a href="{{ route('admin.forms.index') }}"
         class="sidebar-link {{ $isActive('admin.forms') }}">
        <span class="sidebar-link-main">
          <span class="sidebar-link-icon">📝</span>
          <span>فرم‌های پیش‌نیاز نوبت</span>
        </span>
      </a>
    @endif

    {{-- ساختار و منابع کلینیک --}}
    @if($can('services.manage', 'doctors.manage', 'devices.manage', 'schedules.manage', 'branches.manage'))
      <div class="nav-group-label">خدمات و منابع</div>

      @if($can('services.manage'))
        <a href="{{ route('admin.services.index') }}"
           class="sidebar-link {{ $isActive('admin.services') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🩺</span>
            <span>دسته‌ها و خدمات</span>
          </span>
        </a>
      @endif

      @if($can('doctors.manage'))
        <a href="{{ route('admin.doctors.index') }}"
           class="sidebar-link {{ $isActive('admin.doctors') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">👨‍⚕️</span>
            <span>پزشکان</span>
          </span>
        </a>
      @endif

      @if($can('devices.manage'))
        <a href="{{ route('admin.devices.index') }}"
           class="sidebar-link {{ $isActive('admin.devices') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">⚙️</span>
            <span>دستگاه‌ها و نگهداری</span>
          </span>
        </a>
      @endif

      @if($can('schedules.manage'))
        <a href="{{ route('admin.schedules.index') }}"
           class="sidebar-link {{ $isActive('admin.schedules') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🕒</span>
            <span>ساعات کاری و استثناها</span>
          </span>
        </a>
      @endif

      @if($can('branches.manage'))
        <a href="{{ route('admin.branches.index') }}"
           class="sidebar-link {{ $isActive('admin.branches') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🏢</span>
            <span>شعبه‌ها</span>
          </span>
        </a>
      @endif
    @endif

    {{-- مالی و بیمه --}}
    @if($can('payments.view', 'payments.record', 'refunds.manage', 'insurances.manage'))
      <div class="nav-group-label">مالی و بیمه</div>

      @if($can('payments.view', 'payments.record', 'refunds.manage'))
        <a href="{{ route('admin.payments.index') }}"
           class="sidebar-link {{ $isActive('admin.payments') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">💳</span>
            <span>پرداخت‌ها و استرداد</span>
          </span>
        </a>
      @endif

      @if($can('insurances.manage'))
        <a href="{{ route('admin.insurances.index') }}"
           class="sidebar-link {{ $isActive('admin.insurances') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🛡️</span>
            <span>شرکت‌های بیمه</span>
          </span>
        </a>
      @endif

      @if($can('schedules.manage'))
        <a href="{{ route('admin.cancellation-policies.index') }}"
           class="sidebar-link {{ $isActive('admin.cancellation-policies') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">↩️</span>
            <span>قوانین لغو نوبت</span>
          </span>
        </a>
      @endif
    @endif

    {{-- محتوا --}}
    @if($can('content.manage'))
      <div class="nav-group-label">محتوای سایت</div>

      <a href="{{ route('admin.posts.index') }}"
         class="sidebar-link {{ $isActive('admin.posts') }}">
        <span class="sidebar-link-main">
          <span class="sidebar-link-icon">📰</span>
          <span>مقالات وبلاگ</span>
        </span>
      </a>

      <a href="{{ route('admin.contact-messages.index') }}"
         class="sidebar-link {{ $isActive('admin.contact-messages') }}">
        <span class="sidebar-link-main">
          <span class="sidebar-link-icon">✉️</span>
          <span>پیام‌های تماس</span>
        </span>
      </a>
    @endif

    {{-- سیستم و امنیت --}}
    @if($can('staff.manage', 'roles.manage', 'notifications.manage', 'integrations.manage', 'audit_logs.view', 'settings.manage'))
      <div class="nav-group-label">سیستم و امنیت</div>

      @if($can('staff.manage', 'roles.manage'))
        <a href="{{ route('admin.staff.index') }}"
           class="sidebar-link {{ $isActive('admin.staff') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🔐</span>
            <span>پرسنل، نقش‌ها و مجوزها</span>
          </span>
        </a>
      @endif

      @if($can('notifications.manage'))
        <a href="{{ route('admin.notifications.index') }}"
           class="sidebar-link {{ $isActive('admin.notifications') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">📲</span>
            <span>پیامک و نوتیفیکیشن</span>
          </span>
        </a>
      @endif

      @if($can('integrations.manage'))
        <a href="{{ route('admin.integrations.index') }}"
           class="sidebar-link {{ $isActive('admin.integrations') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🔌</span>
            <span>اتصال‌های خارجی (PACS/SMS)</span>
          </span>
        </a>
      @endif

      @if($can('audit_logs.view'))
        <a href="{{ route('admin.audit-logs.index') }}"
           class="sidebar-link {{ $isActive('admin.audit-logs') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">🧾</span>
            <span>لاگ حسابرسی (Audit)</span>
          </span>
        </a>
      @endif

      @if($can('settings.manage'))
        <a href="{{ route('admin.settings.index') }}"
           class="sidebar-link {{ $isActive('admin.settings') }}">
          <span class="sidebar-link-main">
            <span class="sidebar-link-icon">⚡</span>
            <span>تنظیمات کلینیک</span>
          </span>
        </a>
      @endif
    @endif
  </nav>

  <div class="sidebar-footer">
    <a href="{{ url('/frontend/taban-home/index.html') }}" target="_blank" class="btn btn-taban-soft w-100 btn-sm">
      مشاهده سایت اصلی ↗
    </a>
  </div>
</aside>
