@php
  $staff = auth('staff')->user() ?? auth()->user();
  $staffName = $staff->name ?? 'کاربر پنل';
  $staffInitial = mb_substr($staffName, 0, 1);
  $activeBranchName = $activeBranch->name ?? 'شعبه مرکزی تابان';

  // Phase 1: show the real role label of the signed-in staff member
  // (from roles.label) instead of the static "مدیر کل" default.
  $staffRoleLabel = null;
  if ($staff && method_exists($staff, 'roles')) {
    $firstRole = $staff->roles->first();
    $staffRoleLabel = $firstRole->label ?? $firstRole->name ?? null;
  }
@endphp

<header class="admin-topbar">
  <div class="d-flex align-items-center gap-3 flex-grow-1" style="min-width: 0;">
    <button type="button"
            class="btn btn-taban-soft d-lg-none px-2 py-1"
            data-sidebar-toggle
            aria-controls="admin-sidebar"
            aria-expanded="false"
            aria-label="باز و بسته کردن منو">
      ☰
    </button>

    <form action="{{ Route::has('admin.search') ? route('admin.search') : '#' }}" method="GET" class="topbar-search d-none d-md-block" role="search" aria-label="جستجوی پنل">
      <input type="search"
             name="q"
             aria-label="جستجوی سراسری"
             maxlength="100"
             value="{{ request('q') }}"
             placeholder="جستجو با کد نوبت، نام بیمار یا کد ملی...">
    </form>
  </div>

  <div class="d-flex align-items-center gap-2 flex-shrink-0">
    {{-- Branch Switcher (binds to ClinicBranch model) --}}
    <span class="branch-pill d-none d-sm-inline-flex align-items-center gap-1">
      <span>🏢</span>
      <span>{{ $activeBranchName }}</span>
    </span>

    {{-- Staff User Summary + Logout --}}
    <div class="d-flex align-items-center gap-2 ps-2">
      <span class="staff-avatar" aria-hidden="true">{{ $staffInitial }}</span>
      <div class="d-none d-sm-block" style="line-height: 1.2;">
        <div style="font-size: 13px; font-weight: 700;">{{ $staffName }}</div>
        <div style="font-size: 11px; color: var(--muted);">
          @yield('staff_role_label', $staffRoleLabel ?? 'پرسنل تابان')
        </div>
      </div>

      @if(Route::has('admin.logout'))
        <form action="{{ route('admin.logout') }}" method="POST" class="ms-2">
          @csrf
          <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2" title="خروج">خروج</button>
        </form>
      @endif
    </div>
  </div>
</header>
