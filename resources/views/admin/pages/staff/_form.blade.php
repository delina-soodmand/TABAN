@php
  $isEditForm = isset($isEdit) ? (bool) $isEdit : (isset($method) && strtoupper((string) $method) !== 'POST');
  $selectedRoles = old('roles', $memberRoleNames ?? []);
  if (! is_array($selectedRoles)) {
    $selectedRoles = [];
  }
  $isActiveChecked = (bool) old('is_active', $staffMember->is_active ?? true);
  $viewerIsAdmin = isset($viewerIsAdmin) ? (bool) $viewerIsAdmin : false;
@endphp

<form method="POST" action="{{ $action }}" class="surface-card" novalidate>
  @csrf
  @if($isEditForm)
    @method($method)
  @endif

  <div class="surface-card-header">
    <h2 class="surface-card-title">{{ $isEditForm ? 'اطلاعات حساب پرسنلی' : 'اطلاعات حساب پرسنلی جدید' }}</h2>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-4">
      <label for="name" class="form-label small text-muted mb-1">نام و نام خانوادگی (الزامی)</label>
      <input type="text"
             id="name"
             name="name"
             value="{{ old('name', $staffMember->name) }}"
             class="form-control @error('name') is-invalid @enderror"
             maxlength="190"
             required>
      @error('name')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-4">
      <label for="phone" class="form-label small text-muted mb-1">شماره موبایل (الزامی — ورود به پنل با همین شماره)</label>
      <input type="text"
             id="phone"
             name="phone"
             value="{{ old('phone', $staffMember->phone) }}"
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
      <label for="email" class="form-label small text-muted mb-1">ایمیل (اختیاری)</label>
      <input type="email"
             id="email"
             name="email"
             value="{{ old('email', $staffMember->email) }}"
             class="form-control @error('email') is-invalid @enderror"
             dir="ltr"
             maxlength="190">
      @error('email')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-4">
      <label for="password" class="form-label small text-muted mb-1">
        @if($isEditForm)
          رمز عبور جدید (اختیاری — برای تغییر رمز پر کنید؛ حداقل ۸ کاراکتر)
        @else
          رمز عبور (الزامی — حداقل ۸ کاراکتر)
        @endif
      </label>
      <input type="password"
             id="password"
             name="password"
             class="form-control @error('password') is-invalid @enderror"
             dir="ltr"
             autocomplete="new-password"
             maxlength="255"
             @if(! $isEditForm) required @endif>
      @error('password')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      @if($isEditForm)
        <div class="text-muted mt-1" style="font-size: 11.5px;">اگر این فیلد خالی بماند، رمز عبور فعلی تغییر نمی‌کند.</div>
      @endif
    </div>

    <div class="col-12 col-md-4">
      <label for="password_confirmation" class="form-label small text-muted mb-1">تکرار رمز عبور</label>
      <input type="password"
             id="password_confirmation"
             name="password_confirmation"
             class="form-control"
             dir="ltr"
             autocomplete="new-password"
             maxlength="255"
             @if(! $isEditForm) required @endif>
    </div>

    <div class="col-12 col-md-4 d-flex align-items-end">
      <div>
        <input type="hidden" name="is_active" value="0">
        <div class="form-check">
          <input type="checkbox"
                 class="form-check-input"
                 id="is_active"
                 name="is_active"
                 value="1"
                 @checked($isActiveChecked)>
          <label class="form-check-label small" for="is_active">حساب کاربری فعال باشد</label>
        </div>
        @error('is_active')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>
    </div>
  </div>

  <div class="surface-card-header pt-4">
    <h2 class="surface-card-title">{{ $isEditForm ? 'نقش‌های پرسنل' : 'نقش‌های اولیه پرسنل' }}</h2>
  </div>

  @if($canManageRoles)
    <div class="row g-2">
      @foreach($roles as $roleOption)
        @if($roleOption->name !== 'admin' || $viewerIsAdmin)
          <div class="col-12 col-sm-6 col-lg-4">
            <div class="form-check">
              <input type="checkbox"
                     class="form-check-input"
                     id="staff-role-{{ $roleOption->name }}"
                     name="roles[]"
                     value="{{ $roleOption->name }}"
                     @checked(in_array($roleOption->name, $selectedRoles, true))>
              <label class="form-check-label small" for="staff-role-{{ $roleOption->name }}">
                {{ $roleOption->label }}
                <span class="text-muted" dir="ltr">({{ $roleOption->name }})</span>
              </label>
            </div>
          </div>
        @endif
      @endforeach
    </div>

    @if(! $viewerIsAdmin)
      <div class="alert alert-warning rounded-3 border-0 mt-2 mb-0 py-2 small">
        نقش مدیر کل (<span dir="ltr">admin</span>) فقط توسط مدیر کل قابل تخصیص است؛ برای ساخت مدیر کل به صفحهٔ «مدیران کل و سطح دسترسی» بروید.
      </div>
    @endif

    @error('roles')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror
    @error('roles.*')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror

    <div class="text-muted mt-2" style="font-size: 11.5px;">
      حداقل یک نقش باید انتخاب شود. نقش <span dir="ltr">admin</span> به‌صورت خودکار همهٔ مجوزها را دارد.
    </div>
  @else
    <div class="alert alert-warning rounded-3 border-0 mb-0 py-2 small">
      شما مجوز مدیریت نقش‌ها (<span dir="ltr">roles.manage</span>) را ندارید؛ بنابراین نقش‌ها را نمی‌توانید انتخاب کنید.
      @if($isEditForm && count($memberRoleNames) > 0)
        نقش‌های فعلی: {{ implode('، ', $memberRoleNames) }}.
      @endif
      پس از ثبت، مدیر دارای مجوز می‌تواند از صفحهٔ «پرسنل، نقش‌ها و مجوزها» نقش‌ها را تعیین کند.
    </div>
  @endif

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-taban-primary">{{ $isEditForm ? 'ذخیره تغییرات' : 'ثبت پرسنل' }}</button>
    <a href="{{ route('admin.staff.index') }}" class="btn btn-taban-soft">انصراف</a>
  </div>
</form>
