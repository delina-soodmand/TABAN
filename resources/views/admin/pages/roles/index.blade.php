@extends('admin.layouts.master')

@section('title', 'مدیران کل و سطح دسترسی')
@section('page_title', 'مدیران کل و سطح دسترسی')
@section('page_subtitle', 'مدیریت مدیران کل (Super Admins)، ساخت و ارتقای مدیر کل، و ماتریس سطح دسترسی نقش‌ها بر اساس جدول permission_role')

@section('page_actions')
  <a href="#admins" class="btn btn-taban-soft">مدیران کل</a>
  <a href="#matrix" class="btn btn-taban-primary">ماتریس سطح دسترسی نقش‌ها</a>
@endsection

@push('styles')
  <style>
    .role-matrix-card { padding: 0; overflow: hidden; }
    .role-matrix-card > summary {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 8px 14px;
      padding: 16px 18px;
      cursor: pointer;
      list-style: none;
      user-select: none;
    }
    .role-matrix-card > summary::-webkit-details-marker { display: none; }
    .role-matrix-card > summary:hover { background: var(--soft); }
    .role-matrix-card[open] > summary { background: var(--soft); border-block-end: 1px solid var(--line); }
    .role-matrix-heading { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .role-matrix-desc { flex: 1 1 220px; }
    .role-matrix-body { padding: 16px 18px 18px; }
    .role-module {
      border: 1px solid var(--line);
      border-radius: var(--radius-sm);
      padding: 10px 12px;
      background: var(--white);
    }
    .role-module-head {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: 6px 10px;
      padding-block-end: 8px;
      margin-block-end: 8px;
      border-block-end: 1px dashed var(--line);
    }
    .role-module-name { font-weight: 700; font-size: .875rem; color: var(--accent); }
    .role-locked-card { border-inline-start: 4px solid var(--danger-fg); }
    @media (max-width: 575.98px) {
      .role-matrix-card > summary { padding: 12px 14px; }
      .role-matrix-body { padding: 12px 14px 14px; }
    }
  </style>
@endpush

@section('content')
  @php
    $pd = function ($value) {
      return \App\Support\PersianDigits::toPersian((string) $value);
    };

    $formatDateTime = function ($value) use ($pd) {
      if (! $value) {
        return '—';
      }

      return $pd(\App\Support\JalaliDate::label($value, 'Y/m/d H:i'));
    };

    $adminRole = $roles->firstWhere('name', 'admin');
    $storeAdminHasErrors = $errors->has('name') || $errors->has('phone') || $errors->has('email') || $errors->has('password') || $errors->has('is_active');
    $promoteHasErrors = $errors->has('staff_user_id');
    $moduleGroupCount = count($permissionGroups);
  @endphp

  {{-- KPI Row --}}
  <div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
      <x-admin.kpi-card
        label="تعداد مدیران کل فعال"
        :value="$pd($activeAdminsCount)"
        :meta="'از ' . $pd($totalAdminsCount) . ' حساب دارای نقش admin'"
        accent
      />
    </div>
    <div class="col-12 col-md-4">
      <x-admin.kpi-card
        label="تعداد نقش‌ها"
        :value="$pd($rolesCount)"
        meta="۶ نقش قابل تنظیم + مدیر کل قفل‌شده"
      />
    </div>
    <div class="col-12 col-md-4">
      <x-admin.kpi-card
        label="تعداد مجوزها"
        :value="$pd($permissionsCount)"
        :meta="'گروه‌بندی‌شده در ' . $pd($moduleGroupCount) . ' ماژول فارسی'"
      />
    </div>
  </div>

  {{-- Section 1: Super Admins --}}
  <div class="surface-card mb-4" id="admins">
    <div class="surface-card-header flex-wrap">
      <div>
        <h2 class="surface-card-title">مدیران کل (Super Admins)</h2>
        <div class="text-muted small mt-1">
          فقط حساب‌های دارای نقش <span dir="ltr">admin</span> به این صفحه، مدیریت مدیران کل و ماتریس سطح دسترسی نقش‌ها دسترسی دارند.
        </div>
      </div>
      <span class="status-pill status-accent">{{ $pd($activeAdminsCount) }} مدیر کل فعال از {{ $pd($totalAdminsCount) }} حساب</span>
    </div>

    <div class="table-responsive mb-3">
      <table class="table taban-table align-middle">
        <thead>
          <tr>
            <th>مدیر کل</th>
            <th>موبایل / ایمیل</th>
            <th>نقش‌ها</th>
            <th>وضعیت</th>
            <th>آخرین ورود</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($superAdmins as $admin)
            @php
              $isSelf = (int) $admin->id === (int) $currentStaffId;
              $isLastActive = (bool) $admin->is_active && $activeAdminsCount <= 1;
            @endphp
            <tr>
              <td>
                <div class="fw-semibold">{{ $admin->name }}</div>
                <div class="text-muted small" dir="ltr">#{{ $admin->id }}</div>
              </td>
              <td>
                <div dir="ltr">{{ $admin->phone }}</div>
                @if($admin->email)
                  <div class="text-muted small" dir="ltr">{{ $admin->email }}</div>
                @endif
              </td>
              <td>
                @foreach($admin->roles as $roleBadge)
                  <span class="status-pill status-accent" style="margin: 2px;">{{ $roleBadge->label }}</span>
                @endforeach
              </td>
              <td>
                @if($admin->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
                @if($isSelf)
                  <span class="status-pill status-info">حساب شما</span>
                @endif
              </td>
              <td class="small">{{ $formatDateTime($admin->last_login_at) }}</td>
              <td class="text-end">
                @if($isSelf)
                  <span class="status-pill status-neutral">قابل تغییر توسط خودتان نیست</span>
                @elseif($isLastActive)
                  <span class="status-pill status-warn">تنها مدیر کل فعال</span>
                @else
                  <form method="POST" action="{{ route('admin.roles.admins.demote', $admin) }}" class="d-inline">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="btn btn-taban-soft btn-sm py-1 px-2"
                            data-confirm="نقش مدیر کل از «{{ $admin->name }}» برداشته شود؟ نقش‌های دیگر این حساب حفظ می‌شود.">
                      حذف نقش مدیر کل
                    </button>
                  </form>
                @endif
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="text-center text-muted py-4">
                هیچ حساب دارای نقش مدیر کل پیدا نشد. نقش <span dir="ltr">admin</span> را با سیدر <span dir="ltr">RoleSeeder</span> بسازید.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    {{-- Create a brand-new Super Admin --}}
    <details class="admin-form-details mb-3" @if($storeAdminHasErrors || old('_form') === 'store_admin') open @endif>
      <summary>+ افزودن مدیر کل جدید</summary>

      <form method="POST" action="{{ route('admin.roles.admins.store') }}" class="mt-3" autocomplete="off" novalidate>
        @csrf
        <input type="hidden" name="_form" value="store_admin">

        <div class="row g-3">
          <div class="col-12 col-md-4">
            <label for="admin_name" class="form-label small text-muted mb-1">نام و نام خانوادگی (الزامی)</label>
            <input type="text"
                   id="admin_name"
                   name="name"
                   value="{{ old('name') }}"
                   class="form-control @error('name') is-invalid @enderror"
                   maxlength="190"
                   required>
            @error('name')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12 col-md-4">
            <label for="admin_phone" class="form-label small text-muted mb-1">شماره موبایل (الزامی — ورود با همین شماره)</label>
            <input type="text"
                   id="admin_phone"
                   name="phone"
                   value="{{ old('phone') }}"
                   class="form-control @error('phone') is-invalid @enderror"
                   dir="ltr"
                   maxlength="20"
                   inputmode="tel"
                   placeholder="09xxxxxxxxx"
                   required>
            @error('phone')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12 col-md-4">
            <label for="admin_email" class="form-label small text-muted mb-1">ایمیل (اختیاری)</label>
            <input type="email"
                   id="admin_email"
                   name="email"
                   value="{{ old('email') }}"
                   class="form-control @error('email') is-invalid @enderror"
                   dir="ltr"
                   maxlength="190">
            @error('email')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12 col-md-4">
            <label for="admin_password" class="form-label small text-muted mb-1">رمز عبور (الزامی — حداقل ۸ کاراکتر)</label>
            <input type="password"
                   id="admin_password"
                   name="password"
                   class="form-control @error('password') is-invalid @enderror"
                   dir="ltr"
                   autocomplete="new-password"
                   maxlength="255"
                   required>
            @error('password')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12 col-md-4">
            <label for="admin_password_confirmation" class="form-label small text-muted mb-1">تکرار رمز عبور</label>
            <input type="password"
                   id="admin_password_confirmation"
                   name="password_confirmation"
                   class="form-control"
                   dir="ltr"
                   autocomplete="new-password"
                   maxlength="255"
                   required>
          </div>

          <div class="col-12 col-md-4 d-flex align-items-end">
            <div>
              <input type="hidden" name="is_active" value="0">
              <div class="form-check">
                <input type="checkbox"
                       class="form-check-input"
                       id="admin_is_active"
                       name="is_active"
                       value="1"
                       @checked((bool) old('is_active', true))>
                <label class="form-check-label small" for="admin_is_active">حساب مدیر کل فعال باشد</label>
              </div>
              @error('is_active')
                <div class="text-danger small mt-1">{{ $message }}</div>
              @enderror
            </div>
          </div>
        </div>

        <div class="text-muted mt-2" style="font-size: 11.5px;">
          این حساب فقط با نقش <span dir="ltr">admin</span> ساخته می‌شود و به همهٔ بخش‌های پنل دسترسی کامل دارد. رمز عبور در لاگ حسابرسی به‌صورت <span dir="ltr">[REDACTED]</span> ثبت می‌شود.
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
          <button type="submit" class="btn btn-taban-primary">ساخت مدیر کل</button>
        </div>
      </form>
    </details>

    {{-- Promote an existing active staff user --}}
    <details class="admin-form-details" @if($promoteHasErrors || old('_form') === 'promote_admin') open @endif>
      <summary>+ ارتقای پرسنل موجود به مدیر کل</summary>

      @if($promotableStaff->isEmpty())
        <div class="alert alert-warning rounded-3 border-0 mb-0 mt-3 py-2 small">
          هیچ پرسنل فعالی بدون نقش مدیر کل برای ارتقا وجود ندارد. ابتدا از صفحهٔ «پرسنل، نقش‌ها و مجوزها» یک حساب فعال بسازید.
        </div>
      @else
        <form method="POST" action="{{ route('admin.roles.admins.promote') }}" class="mt-3" autocomplete="off">
          @csrf
          <input type="hidden" name="_form" value="promote_admin">

          <div class="row g-3 align-items-end">
            <div class="col-12 col-md-8">
              <label for="promote_staff_user_id" class="form-label small text-muted mb-1">پرسنل فعال (نقش‌های فعلی او حفظ می‌شود)</label>
              <select id="promote_staff_user_id"
                      name="staff_user_id"
                      class="form-select @error('staff_user_id') is-invalid @enderror"
                      required>
                <option value="">— انتخاب پرسنل —</option>
                @foreach($promotableStaff as $candidate)
                  <option value="{{ $candidate->id }}" @selected((string) old('staff_user_id') === (string) $candidate->id)>
                    {{ $candidate->name }} — {{ $candidate->phone }}@if($candidate->roles->isNotEmpty()) ({{ $candidate->roles->pluck('label')->implode('، ') }})@else (بدون نقش)@endif
                  </option>
                @endforeach
              </select>
              @error('staff_user_id')
                <div class="text-danger small mt-1">{{ $message }}</div>
              @enderror
            </div>

            <div class="col-12 col-md-4">
              <button type="submit"
                      class="btn btn-taban-primary w-100"
                      data-confirm="این پرسنل به مدیر کل (Super Admin) ارتقا یابد و دسترسی کامل به همهٔ بخش‌ها بگیرد؟">
                ارتقا به مدیر کل
              </button>
            </div>
          </div>
        </form>
      @endif
    </details>
  </div>

  {{-- Section 2: Role-Permission Matrix --}}
  <div id="matrix" class="mb-3">
    <div class="mb-3">
      <h2 class="surface-card-title mb-1">ماتریس سطح دسترسی نقش‌ها (<span dir="ltr">permission_role</span>)</h2>
      <div class="text-muted small">
        برای هر نقش، مجوزهای دلخواه را تیک بزنید و دکمهٔ «ذخیرهٔ دسترسی‌های این نقش» را بزنید؛ هر تغییر روی جدول
        <span dir="ltr">permission_role</span> اعمال و در لاگ حسابرسی ثبت می‌شود.
      </div>
    </div>

    <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-3" role="alert">
      🔒 نقش مدیر کل (<span dir="ltr">admin</span>) همیشه دسترسی کامل دارد و قابل محدودکردن نیست؛ این نقش هیچ‌وقت از این ماتریس کم نمی‌شود.
    </div>

    @if($adminRole)
      <div class="surface-card role-locked-card mb-3" id="role-admin">
        <div class="surface-card-header flex-wrap mb-2">
          <div>
            <h2 class="surface-card-title">
              {{ $adminRole->label }}
              <span class="text-muted small" dir="ltr">(admin)</span>
            </h2>
            <div class="text-muted small">{{ $adminRole->description ?: 'دسترسی کامل به همهٔ بخش‌ها' }}</div>
          </div>
          <span class="status-pill status-danger">🔒 دسترسی کامل — غیرقابل تغییر</span>
        </div>
        <div class="role-permissions">
          <span class="status-pill status-accent">همهٔ {{ $pd($permissionsCount) }} مجوز به‌صورت خودکار فعال است</span>
          <span class="status-pill status-neutral">در <span dir="ltr">StaffUser::hasPermission()</span> نقش admin همیشه پاسخ true دارد</span>
        </div>
      </div>
    @else
      <div class="alert alert-warning rounded-4 border-0 shadow-sm mb-3" role="alert">
        نقش <span dir="ltr">admin</span> در جدول نقش‌ها پیدا نشد. برای ساخت آن، سیدر <span dir="ltr">RoleSeeder</span> را اجرا کنید.
      </div>
    @endif

    @foreach($roles as $role)
      @if($role->name !== 'admin')
        @php
          $rolePermissionIds = $role->permissions->pluck('id')->map(static fn ($id) => (int) $id)->all();
          $rolePermissionCount = count($rolePermissionIds);
        @endphp

        <details class="surface-card role-matrix-card mb-3" id="role-{{ $role->id }}" @if((string) old('_role_id') === (string) $role->id) open @endif>
          <summary class="role-matrix-summary">
            <span class="role-matrix-heading">
              <span class="fw-bold">{{ $role->label }}</span>
              <span class="status-pill status-neutral" dir="ltr">{{ $role->name }}</span>
            </span>
            <span class="text-muted small role-matrix-desc">{{ $role->description ?: '—' }}</span>
            <span class="status-pill status-info">{{ $pd($rolePermissionCount) }} مجوز</span>
          </summary>

          <div class="role-matrix-body">
            <form method="POST" action="{{ route('admin.roles.permissions.update', $role) }}" class="role-matrix-form">
              @csrf
              @method('PATCH')
              <input type="hidden" name="_role_id" value="{{ $role->id }}">

              <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" class="btn btn-taban-soft btn-sm py-1 px-2" data-role-check-all="role-{{ $role->id }}">انتخاب همهٔ مجوزهای این نقش</button>
                <button type="button" class="btn btn-taban-soft btn-sm py-1 px-2" data-role-check-none="role-{{ $role->id }}">هیچ‌کدام از مجوزهای این نقش</button>
              </div>

              @foreach($permissionGroups as $group)
                @php
                  $groupDomKey = 'role-' . $role->id . '-group-' . $group['key'];
                @endphp

                <div class="role-module mb-3" data-module="{{ $group['key'] }}">
                  <div class="role-module-head">
                    <span class="role-module-name">{{ $group['label'] }}</span>
                    <span class="d-inline-flex flex-wrap gap-1">
                      <button type="button" class="btn btn-taban-soft btn-sm py-0 px-2" data-check-group-all="{{ $groupDomKey }}">انتخاب همه</button>
                      <button type="button" class="btn btn-taban-soft btn-sm py-0 px-2" data-check-group-none="{{ $groupDomKey }}">هیچ‌کدام</button>
                    </span>
                  </div>

                  <div class="row g-2">
                    @foreach($group['permissions'] as $permission)
                      <div class="col-12 col-sm-6 col-xl-4">
                        <div class="form-check">
                          <input type="checkbox"
                                 class="form-check-input"
                                 id="perm-{{ $role->id }}-{{ $permission->id }}"
                                 name="permissions[]"
                                 value="{{ $permission->id }}"
                                 data-role="role-{{ $role->id }}"
                                 data-group="{{ $groupDomKey }}"
                                 @checked(in_array((int) $permission->id, $rolePermissionIds, true))>
                          <label class="form-check-label small" for="perm-{{ $role->id }}-{{ $permission->id }}">
                            {{ $permission->label }}
                            <span class="text-muted" dir="ltr">({{ $permission->name }})</span>
                          </label>
                        </div>
                      </div>
                    @endforeach
                  </div>
                </div>
              @endforeach

              <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                <button type="submit" class="btn btn-taban-primary">ذخیرهٔ دسترسی‌های این نقش</button>
                <button type="reset" class="btn btn-taban-soft">بازگردانی به وضعیت ذخیره‌شده</button>
                <span class="text-muted small">تعداد مجوزهای فعلی: {{ $pd($rolePermissionCount) }} از {{ $pd($permissionsCount) }}</span>
              </div>
            </form>
          </div>
        </details>
      @endif
    @endforeach
  </div>
@endsection

@push('scripts')
  <script>
    (function () {
      function setChecked(selector, checked) {
        var boxes = document.querySelectorAll(selector);
        for (var i = 0; i < boxes.length; i++) {
          boxes[i].checked = checked;
        }
      }

      var groupAll = document.querySelectorAll('[data-check-group-all]');
      for (var i = 0; i < groupAll.length; i++) {
        groupAll[i].addEventListener('click', function () {
          setChecked('input[type="checkbox"][data-group="' + this.getAttribute('data-check-group-all') + '"]', true);
        });
      }

      var groupNone = document.querySelectorAll('[data-check-group-none]');
      for (var j = 0; j < groupNone.length; j++) {
        groupNone[j].addEventListener('click', function () {
          setChecked('input[type="checkbox"][data-group="' + this.getAttribute('data-check-group-none') + '"]', false);
        });
      }

      var roleAll = document.querySelectorAll('[data-role-check-all]');
      for (var k = 0; k < roleAll.length; k++) {
        roleAll[k].addEventListener('click', function () {
          setChecked('input[type="checkbox"][data-role="' + this.getAttribute('data-role-check-all') + '"]', true);
        });
      }

      var roleNone = document.querySelectorAll('[data-role-check-none]');
      for (var m = 0; m < roleNone.length; m++) {
        roleNone[m].addEventListener('click', function () {
          setChecked('input[type="checkbox"][data-role="' + this.getAttribute('data-role-check-none') + '"]', false);
        });
      }

      // Open the <details> card addressed by the URL hash (#role-12 or #admins).
      function openFromHash() {
        if (!window.location.hash) {
          return;
        }

        var target = document.getElementById(window.location.hash.substring(1));
        if (target && target.tagName === 'DETAILS') {
          target.open = true;
          if (typeof target.scrollIntoView === 'function') {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }
        }
      }

      openFromHash();
    })();
  </script>
@endpush
