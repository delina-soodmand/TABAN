@extends('admin.layouts.master')

@section('title', 'افزودن پزشک')
@section('page_title', 'افزودن پزشک')
@section('page_subtitle', 'ساخت پزشک جدید (حساب کاربری + پروفایل) یا اتصال پروفایل پزشک به پرسنل موجود')

@section('page_actions')
  <a href="{{ route('admin.doctors.index') }}" class="btn btn-taban-soft">بازگشت به فهرست پزشکان</a>
@endsection

@section('content')
  @php
    $mode = (string) old('mode', 'new');
    if (! in_array($mode, ['new', 'existing'], true)) {
      $mode = 'new';
    }
    $selectedStaffId = (string) old('staff_user_id', '');
  @endphp

  <form method="POST" action="{{ route('admin.doctors.store') }}" class="surface-card" novalidate>
    @csrf

    <div class="surface-card-header">
      <h2 class="surface-card-title">۱) حالت ثبت پزشک</h2>
    </div>

    <div class="row g-2 mb-2">
      <div class="col-12 col-lg-6">
        <div class="border rounded-3 p-3 h-100">
          <div class="form-check">
            <input type="radio"
                   class="form-check-input"
                   id="doctor-mode-new"
                   name="mode"
                   value="new"
                   @checked($mode === 'new')>
            <label class="form-check-label" for="doctor-mode-new">
              <strong>حالت ۱ — ساخت پزشک جدید (حساب کاربری + پروفایل)</strong>
            </label>
          </div>
          <div class="text-muted small mt-1">
            یک حساب کاربری پرسنلی تازه ساخته می‌شود، نقش <span dir="ltr">doctor</span> (در صورت وجود در جدول نقش‌ها) داده می‌شود و پروفایل پزشک در همان تراکنش ساخته می‌شود.
          </div>
        </div>
      </div>

      <div class="col-12 col-lg-6">
        <div class="border rounded-3 p-3 h-100">
          <div class="form-check">
            <input type="radio"
                   class="form-check-input"
                   id="doctor-mode-existing"
                   name="mode"
                   value="existing"
                   @checked($mode === 'existing')>
            <label class="form-check-label" for="doctor-mode-existing">
              <strong>حالت ۲ — اتصال به پرسنل موجود</strong>
            </label>
          </div>
          <div class="text-muted small mt-1">
            فقط پرسنلی که هنوز پروفایل پزشک ندارند نمایش داده می‌شوند. حساب کاربری و نقش‌های پرسنل موجود تغییری نمی‌کند.
          </div>
        </div>
      </div>
    </div>

    @error('mode')
      <div class="text-danger small mb-2">{{ $message }}</div>
    @enderror

    {{-- ===================== Mode 1: new staff account ===================== --}}
    <div id="doctor-panel-new" class="mt-3" style="{{ $mode === 'new' ? '' : 'display: none;' }}">
      <div class="surface-card-header pt-0 px-0">
        <h2 class="surface-card-title">۲) اطلاعات حساب کاربری پزشک جدید</h2>
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label for="name" class="form-label small text-muted mb-1">نام و نام خانوادگی (الزامی)</label>
          <input type="text"
                 id="name"
                 name="name"
                 value="{{ old('name') }}"
                 class="form-control @error('name') is-invalid @enderror"
                 maxlength="190"
                 placeholder="مثلاً دکتر سارا محمدی">
          @error('name')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-4">
          <label for="phone" class="form-label small text-muted mb-1">شماره موبایل (الزامی — ورود به پنل با همین شماره)</label>
          <input type="text"
                 id="phone"
                 name="phone"
                 value="{{ old('phone') }}"
                 class="form-control @error('phone') is-invalid @enderror"
                 dir="ltr"
                 maxlength="20"
                 inputmode="tel"
                 placeholder="09xxxxxxxxx">
          @error('phone')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-4">
          <label for="email" class="form-label small text-muted mb-1">ایمیل (اختیاری)</label>
          <input type="email"
                 id="email"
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
          <label for="password" class="form-label small text-muted mb-1">رمز عبور (الزامی — حداقل ۸ کاراکتر)</label>
          <input type="password"
                 id="password"
                 name="password"
                 class="form-control @error('password') is-invalid @enderror"
                 dir="ltr"
                 autocomplete="new-password"
                 maxlength="255">
          @error('password')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-4">
          <label for="password_confirmation" class="form-label small text-muted mb-1">تکرار رمز عبور</label>
          <input type="password"
                 id="password_confirmation"
                 name="password_confirmation"
                 class="form-control"
                 dir="ltr"
                 autocomplete="new-password"
                 maxlength="255">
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
                     @checked((bool) old('is_active', true))>
              <label class="form-check-label small" for="is_active">حساب کاربری فعال باشد</label>
            </div>
            @error('is_active')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>
        </div>
      </div>
    </div>

    {{-- ===================== Mode 2: existing staff user ===================== --}}
    <div id="doctor-panel-existing" class="mt-3" style="{{ $mode === 'existing' ? '' : 'display: none;' }}">
      <div class="surface-card-header pt-0 px-0">
        <h2 class="surface-card-title">۲) انتخاب پرسنل موجود</h2>
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label for="staff_user_id" class="form-label small text-muted mb-1">پرسنل بدون پروفایل پزشک</label>
          <select id="staff_user_id"
                  name="staff_user_id"
                  class="form-select @error('staff_user_id') is-invalid @enderror">
            <option value="">— انتخاب پرسنل —</option>
            @forelse($availableStaff as $staffOption)
              <option value="{{ $staffOption->id }}" @selected($selectedStaffId === (string) $staffOption->id)>
                {{ $staffOption->name }} — {{ $staffOption->phone }}@if(! $staffOption->is_active) (غیرفعال)@endif
              </option>
            @empty
              <option value="" disabled>پرسنلی بدون پروفایل پزشک وجود ندارد</option>
            @endforelse
          </select>
          @error('staff_user_id')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
          <div class="text-muted mt-1" style="font-size: 11.5px;">
            اگر پرسنل در فهرست نیست، یعنی یا قبلاً پروفایل پزشک دارد یا حذف شده است. برای ساخت حساب تازه، حالت ۱ را انتخاب کنید.
          </div>
        </div>
      </div>
    </div>

    {{-- ===================== Doctor profile fields (both modes) ===================== --}}
    <div class="surface-card-header pt-4 px-0">
      <h2 class="surface-card-title">۳) اطلاعات پروفایل پزشک</h2>
    </div>

    @include('admin.pages.doctors._profile_fields', ['doctorProfile' => $doctorProfile])

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button type="submit" class="btn btn-taban-primary">ثبت پزشک</button>
      <a href="{{ route('admin.doctors.index') }}" class="btn btn-taban-soft">انصراف</a>
    </div>
  </form>
@endsection

@push('scripts')
  <script>
    (function () {
      var radios = document.querySelectorAll('input[name="mode"]');
      var panels = {
        'new': document.getElementById('doctor-panel-new'),
        'existing': document.getElementById('doctor-panel-existing')
      };

      function sync() {
        var checked = document.querySelector('input[name="mode"]:checked');
        var value = checked ? checked.value : 'new';

        Object.keys(panels).forEach(function (key) {
          if (!panels[key]) return;
          panels[key].style.display = value === key ? '' : 'none';
        });
      }

      radios.forEach(function (radio) {
        radio.addEventListener('change', sync);
      });

      sync();
    })();
  </script>
@endpush
