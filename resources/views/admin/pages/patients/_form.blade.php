@php
  $isEdit = isset($method) && strtoupper((string) $method) !== 'POST';
@endphp

<form method="POST" action="{{ $action }}" class="surface-card">
  @csrf
  @if($isEdit)
    @method($method)
  @endif

  <div class="surface-card-header">
    <h2 class="surface-card-title">اطلاعات هویتی بیمار</h2>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-4">
      <label for="first_name" class="form-label small text-muted mb-1">نام (الزامی)</label>
      <input type="text"
             id="first_name"
             name="first_name"
             value="{{ old('first_name', $patient->first_name) }}"
             class="form-control @error('first_name') is-invalid @enderror"
             maxlength="120"
             required>
      @error('first_name')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-4">
      <label for="last_name" class="form-label small text-muted mb-1">نام خانوادگی (الزامی)</label>
      <input type="text"
             id="last_name"
             name="last_name"
             value="{{ old('last_name', $patient->last_name) }}"
             class="form-control @error('last_name') is-invalid @enderror"
             maxlength="120"
             required>
      @error('last_name')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-4">
      <label for="national_code" class="form-label small text-muted mb-1">کد ملی</label>
      <input type="text"
             id="national_code"
             name="national_code"
             value="{{ old('national_code', $patient->national_code) }}"
             class="form-control @error('national_code') is-invalid @enderror"
             dir="ltr"
             maxlength="20"
             placeholder="مثلاً 0012345678">
      @error('national_code')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="text-muted mt-1" style="font-size: 11.5px;">
        برای بیماران اتباع خارجی، کد ملی اختیاری است و شماره پاسپورت ملاک خواهد بود.
      </div>
    </div>

    <div class="col-12 col-md-4">
      <div class="form-check mt-4 pt-2">
        <input type="checkbox"
               class="form-check-input @error('is_foreign') is-invalid @enderror"
               id="is_foreign"
               name="is_foreign"
               value="1"
               @checked(old('is_foreign', $patient->is_foreign ?? false))>
        <label class="form-check-label fw-semibold" for="is_foreign">
          اتباع خارجی (دارای شماره پاسپورت)
        </label>
        @error('is_foreign')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          با تیک زدن این گزینه، شماره پاسپورت الزامی و کد ملی اختیاری می‌شود.
        </div>
      </div>
    </div>

    <div class="col-12 col-md-4">
      <label for="passport_number" class="form-label small text-muted mb-1">شماره پاسپورت (اتباع خارجی)</label>
      <input type="text"
             id="passport_number"
             name="passport_number"
             value="{{ old('passport_number', $patient->passport_number ?? '') }}"
             class="form-control @error('passport_number') is-invalid @enderror"
             dir="ltr"
             maxlength="20"
             autocomplete="off"
             placeholder="مثلاً A1234567">
      @error('passport_number')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="text-muted mt-1" style="font-size: 11.5px;">
        ۶ تا ۲۰ کاراکتر انگلیسی، رقم یا خط تیره؛ خودکار به حروف بزرگ تبدیل می‌شود.
      </div>
    </div>

    <div class="col-12 col-md-4">
      <label for="patient_code" class="form-label small text-muted mb-1">شماره پرونده کلینیک</label>
      <input type="text"
             id="patient_code"
             name="patient_code"
             value="{{ old('patient_code', $patient->patient_code) }}"
             class="form-control @error('patient_code') is-invalid @enderror"
             dir="ltr"
             maxlength="32"
             placeholder="شماره پروندهٔ بیمار در بایگانی کلینیک (اختیاری)">
      @error('patient_code')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-4">
      <label for="phone" class="form-label small text-muted mb-1">شماره موبایل (الزامی)</label>
      <input type="text"
             id="phone"
             name="phone"
             value="{{ old('phone', $patient->phone) }}"
             class="form-control @error('phone') is-invalid @enderror"
             dir="ltr"
             maxlength="20"
             placeholder="09xxxxxxxxx"
             required>
      @error('phone')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="text-muted mt-1" style="font-size: 11.5px;">
        شمارهٔ موبایل یکتا نیست؛ برای شمارهٔ مشترک خانواده می‌توانید همان شماره را دوباره ثبت کنید.
      </div>
    </div>

    <div class="col-12 col-md-4">
      <label for="email" class="form-label small text-muted mb-1">ایمیل</label>
      <input type="email"
             id="email"
             name="email"
             value="{{ old('email', $patient->email) }}"
             class="form-control @error('email') is-invalid @enderror"
             dir="ltr"
             maxlength="190">
      @error('email')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-6 col-md-3">
      <label for="gender" class="form-label small text-muted mb-1">جنسیت (الزامی)</label>
      <select id="gender" name="gender" class="form-select @error('gender') is-invalid @enderror" required>
        @foreach($genders as $value => $label)
          <option value="{{ $value }}" @selected(old('gender', $patient->gender ?: 'unknown') === $value)>{{ $label }}</option>
        @endforeach
      </select>
      @error('gender')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-6 col-md-3">
      @php
        // The picker shows/accepts a Jalali date; the controllers accept either
        // Jalali or Gregorian in birth_date, so a single field submits cleanly.
        $birthDateValue = old('birth_date');

        if ($birthDateValue === null || $birthDateValue === '') {
          $birthDateValue = $patient->birth_date
            ? \App\Support\JalaliDate::toJalaliString($patient->birth_date, 'Y/m/d')
            : '';
        } elseif (! \App\Support\JalaliDate::looksLikeJalali((string) $birthDateValue)) {
          $birthDateParsed = \App\Support\JalaliDate::parseInput((string) $birthDateValue);
          $birthDateValue = $birthDateParsed
            ? \App\Support\JalaliDate::toJalaliString($birthDateParsed, 'Y/m/d')
            : $birthDateValue;
        }
      @endphp
      <label for="birth_date" class="form-label small text-muted mb-1">تاریخ تولد (شمسی)</label>
      <input type="text"
             id="birth_date"
             name="birth_date"
             value="{{ $birthDateValue }}"
             class="form-control @error('birth_date') is-invalid @enderror"
             data-jalali-picker
             autocomplete="off"
             placeholder="۱۳۸۰/۰۷/۰۷">
      @error('birth_date')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-6 col-md-3">
      <label for="landline" class="form-label small text-muted mb-1">تلفن ثابت</label>
      <input type="text"
             id="landline"
             name="landline"
             value="{{ old('landline', $patient->landline) }}"
             class="form-control @error('landline') is-invalid @enderror"
             dir="ltr"
             maxlength="20">
      @error('landline')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-6 col-md-3">
      <label for="province" class="form-label small text-muted mb-1">استان</label>
      <input type="text"
             id="province"
             name="province"
             value="{{ old('province', $patient->province) }}"
             class="form-control @error('province') is-invalid @enderror"
             maxlength="120">
      @error('province')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-6 col-md-3">
      <label for="city" class="form-label small text-muted mb-1">شهر</label>
      <input type="text"
             id="city"
             name="city"
             value="{{ old('city', $patient->city) }}"
             class="form-control @error('city') is-invalid @enderror"
             maxlength="120"
             placeholder="مثلاً ساری">
      @error('city')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12">
      <label for="address" class="form-label small text-muted mb-1">نشانی</label>
      <textarea id="address"
                name="address"
                rows="2"
                class="form-control @error('address') is-invalid @enderror"
                maxlength="2000">{{ old('address', $patient->address) }}</textarea>
      @error('address')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12">
      <label for="general_notes" class="form-label small text-muted mb-1">یادداشت عمومی پرونده</label>
      <textarea id="general_notes"
                name="general_notes"
                rows="2"
                class="form-control @error('general_notes') is-invalid @enderror"
                maxlength="2000"
                placeholder="مثلاً حساسیت دارویی، پروتز، دستگاه تنظیم‌کننده قلبی و ...">{{ old('general_notes', $patient->general_notes) }}</textarea>
      @error('general_notes')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>
  </div>

  <div class="d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-taban-primary">{{ $isEdit ? 'ذخیره تغییرات' : 'ثبت بیمار' }}</button>
    <a href="{{ $isEdit ? route('admin.patients.show', $patient) : route('admin.patients.index') }}" class="btn btn-taban-soft">انصراف</a>
  </div>
</form>
