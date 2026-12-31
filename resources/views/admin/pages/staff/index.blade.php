@extends('admin.layouts.master')

@section('title', 'پرسنل، نقش‌ها و مجوزها')
@section('page_title', 'پرسنل، نقش‌ها و مجوزها')
@section('page_subtitle', 'مدیریت حساب‌های پرسنلی، ۷ نقش کلینیک و فعال/غیرفعال کردن حساب‌ها')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $staffUser = auth('staff')->user();
    $can = function (string $permission) use ($staffUser): bool {
      return $staffUser && method_exists($staffUser, 'hasPermission') && $staffUser->hasPermission($permission);
    };
    $canManageRoles = $can('roles.manage');
    $canToggleActive = $can('staff.manage');
  @endphp

  {{-- Roles overview --}}
  <div class="surface-card mb-3 p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">نقش‌های کلینیک ({{ $roles->count() }} نقش)</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>برچسب نقش</th>
            <th>نام (name)</th>
            <th>توضیح</th>
            <th>مجوزها</th>
          </tr>
        </thead>
        <tbody>
          @foreach($roles as $role)
            <tr>
              <td class="fw-semibold">{{ $role->label }}</td>
              <td dir="ltr"><span class="status-pill status-neutral">{{ $role->name }}</span></td>
              <td class="small text-muted">{{ $role->description ?: '—' }}</td>
              <td>
                @if($role->name === 'admin')
                  <span class="status-pill status-accent">دسترسی کامل به همهٔ بخش‌ها</span>
                @else
                  @foreach($role->permissions as $permission)
                    <span class="status-pill status-neutral" dir="ltr" style="margin: 2px;">{{ $permission->name }}</span>
                  @endforeach
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </div>

  {{-- Filters --}}
  <form method="GET" action="{{ route('admin.staff.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small text-muted mb-1" for="staff-q">جستجو</label>
        <input type="text" id="staff-q" name="q" value="{{ $search }}" class="form-control" placeholder="نام، موبایل یا ایمیل پرسنل">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small text-muted mb-1" for="staff-role">نقش</label>
        <select id="staff-role" name="role" class="form-select">
          <option value="">همه نقش‌ها</option>
          @foreach($roles as $roleOption)
            <option value="{{ $roleOption->name }}" @selected($roleFilter === $roleOption->name)>{{ $roleOption->label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="staff-state">وضعیت</label>
        <select id="staff-state" name="state" class="form-select">
          <option value="">همه</option>
          <option value="active" @selected($state === 'active')>فعال</option>
          <option value="inactive" @selected($state === 'inactive')>غیرفعال</option>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال فیلتر</button>
      </div>
    </div>
  </form>

  {{-- Staff list --}}
  @forelse($staffMembers as $staffMember)
    @php
      $isSelf = (int) $staffMember->id === (int) $currentStaffId;
      $memberRoleNames = $staffMember->roles->pluck('name')->all();
    @endphp
    <div class="surface-card mb-3">
      <div class="surface-card-header">
        <div>
          <h2 class="surface-card-title">
            {{ $staffMember->name }}
            @if($isSelf)
              <span class="status-pill status-info">حساب شما</span>
            @endif
          </h2>
          <div class="text-muted small">
            <span dir="ltr">{{ $staffMember->phone }}</span>
            @if($staffMember->email)
              — <span dir="ltr">{{ $staffMember->email }}</span>
            @endif
            — آخرین ورود: {{ $formatDate($staffMember->last_login_at) }}
          </div>
          <div class="mt-1">
            @forelse($staffMember->roles as $memberRole)
              <span class="status-pill status-accent" style="margin: 2px;">{{ $memberRole->label }}</span>
            @empty
              <span class="status-pill status-warn">بدون نقش</span>
            @endforelse
          </div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
          @if($staffMember->is_active)
            <span class="status-pill status-ok">فعال</span>
          @else
            <span class="status-pill status-neutral">غیرفعال</span>
          @endif

          @if($canToggleActive && ! $isSelf)
            <form method="POST" action="{{ route('admin.staff.toggle-active', $staffMember) }}">
              @csrf
              @method('PATCH')
              <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                {{ $staffMember->is_active ? 'غیرفعال کردن حساب' : 'فعال کردن حساب' }}
              </button>
            </form>
          @endif
        </div>
      </div>

      @if($isSelf)
        <div class="text-muted small mb-2">
          حساب خودتان را نمی‌توانید غیرفعال کنید یا نقش admin را از آن بردارید.
        </div>
      @endif

      @if($canManageRoles)
        <details>
          <summary class="small fw-semibold" style="cursor: pointer;">ویرایش نقش‌های این پرسنل</summary>

          <form method="POST" action="{{ route('admin.staff.roles.update', $staffMember) }}" class="mt-3">
            @csrf
            @method('PATCH')

            <div class="row g-2">
              @foreach($roles as $roleOption)
                <div class="col-12 col-sm-6 col-lg-4">
                  <div class="form-check">
                    <input type="checkbox"
                           class="form-check-input"
                           id="role-{{ $staffMember->id }}-{{ $roleOption->name }}"
                           name="roles[]"
                           value="{{ $roleOption->name }}"
                           @checked(in_array($roleOption->name, $memberRoleNames, true))>
                    <label class="form-check-label small" for="role-{{ $staffMember->id }}-{{ $roleOption->name }}">
                      {{ $roleOption->label }}
                      <span class="text-muted" dir="ltr">({{ $roleOption->name }})</span>
                    </label>
                  </div>
                </div>
              @endforeach
            </div>

            <div class="text-muted mt-2" style="font-size: 11.5px;">
              نقش <span dir="ltr">admin</span> به‌صورت خودکار همهٔ مجوزها را دارد. حداقل یک نقش باید انتخاب شود.
            </div>

            <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 mt-3">ذخیره نقش‌ها</button>
          </form>
        </details>
      @endif
    </div>
  @empty
    <div class="surface-card text-center text-muted py-5">
      پرسنلی با این فیلتر پیدا نشد.
    </div>
  @endforelse

  @if(method_exists($staffMembers, 'links'))
    <div class="d-flex justify-content-center">
      {{ $staffMembers->withQueryString()->links() }}
    </div>
  @endif
@endsection
