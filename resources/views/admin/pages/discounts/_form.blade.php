@php
  $isEdit = strtoupper((string) ($method ?? 'POST')) !== 'POST';

  $displayNumber = function ($value) {
    if ($value === null || $value === '') {
      return '';
    }

    return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
  };

  $startsJalali = old(
      'starts_at_jalali',
      $discount->starts_at ? \App\Support\JalaliDate::toJalaliString($discount->starts_at, 'Y/m/d') : ''
  );
  $startsGregorian = old('starts_at', $discount->starts_at ? $discount->starts_at->toDateString() : '');

  $endsJalali = old(
      'ends_at_jalali',
      $discount->ends_at ? \App\Support\JalaliDate::toJalaliString($discount->ends_at, 'Y/m/d') : ''
  );
  $endsGregorian = old('ends_at', $discount->ends_at ? $discount->ends_at->toDateString() : '');

  $currentType = old('discount_type', $discount->discount_type ?: 'percentage');
  $currentAppliesTo = old('applies_to', $discount->applies_to ?: 'online_booking');
  $currentCategory = (string) old('service_category_id', $discount->service_category_id ?? '');
  $currentService = (string) old('service_id', $discount->service_id ?? '');

  $valueDefault = $currentType === 'fixed' && $discount->value !== null
      ? \App\Support\Money::rialsToToman($discount->value)
      : $discount->value;

  $maxDiscountDefault = $discount->max_discount_amount !== null
      ? \App\Support\Money::rialsToToman($discount->max_discount_amount)
      : null;

  $minOrderDefault = $discount->min_order_amount !== null
      ? \App\Support\Money::rialsToToman($discount->min_order_amount)
      : null;

  $isActiveChecked = old('_token') ? (bool) old('is_active') : (bool) $discount->is_active;
@endphp

<form method="POST" action="{{ $action }}" class="surface-card" autocomplete="off">
  @csrf
  @if($isEdit)
    @method($method)
  @endif

  <div class="surface-card-header">
    <h2 class="surface-card-title">اطلاعات تخفیف</h2>
    <span class="status-pill status-neutral">ریال در دیتابیس · نمایش به تومان</span>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-6">
      <label for="discount-name" class="form-label small text-muted mb-1">نام تخفیف (الزامی)</label>
      <input type="text"
             id="discount-name"
             name="name"
             value="{{ old('name', $discount->name) }}"
             class="form-control @error('name') is-invalid @enderror"
             maxlength="190"
             placeholder="مثلاً تخفیف ۲۰ درصدی رزرو آنلاین"
             required>
      @error('name')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="discount-code" class="form-label small text-muted mb-1">کد کوپن (اختیاری — برای تخفیف خودکار خالی بگذارید)</label>
      <input type="text"
             id="discount-code"
             name="code"
             value="{{ old('code', $discount->code) }}"
             class="form-control @error('code') is-invalid @enderror"
             dir="ltr"
             maxlength="40"
             placeholder="NOWRUZ25">
      @error('code')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">کد به حروف بزرگ انگلیسی و بدون فاصله ذخیره می‌شود (حروف، اعداد، «-» و «_»). اگر خالی باشد یک قاعدهٔ خودکار مثل تخفیف رزرو آنلاین است.</div>
    </div>

    <div class="col-12 col-md-6">
      <label for="discount-applies-to" class="form-label small text-muted mb-1">محدودهٔ کاربرد (الزامی)</label>
      <select id="discount-applies-to" name="applies_to" class="form-select @error('applies_to') is-invalid @enderror" required>
        @foreach($appliesToLabels as $value => $label)
          <option value="{{ $value }}" @selected($currentAppliesTo === $value)>{{ $label }}</option>
        @endforeach
      </select>
      @error('applies_to')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">«رزرو آنلاین» تخفیف خودکار سایت است، «کد کوپن» با وارد کردن کد توسط پذیرش/بیمار اعمال می‌شود و «خدمت خاص» فقط برای یک خدمت است.</div>
    </div>

    <div class="col-12 col-md-3">
      <label for="discount-type" class="form-label small text-muted mb-1">نوع تخفیف (الزامی)</label>
      <select id="discount-type" name="discount_type" class="form-select @error('discount_type') is-invalid @enderror" required>
        @foreach($discountTypeLabels as $value => $label)
          <option value="{{ $value }}" @selected($currentType === $value)>{{ $label }}</option>
        @endforeach
      </select>
      @error('discount_type')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-3">
      <label for="discount-value" id="discount-value-label" class="form-label small text-muted mb-1">
        مقدار تخفیف ({{ $currentType === 'fixed' ? 'تومان' : 'درصد ٪' }}) — الزامی
      </label>
      <input type="text"
             id="discount-value"
             name="value"
             value="{{ old('value', $displayNumber($valueDefault)) }}"
             class="form-control @error('value') is-invalid @enderror"
             inputmode="decimal"
             dir="ltr"
             placeholder="{{ $currentType === 'fixed' ? '50000' : '20' }}"
             required>
      @error('value')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text" id="discount-value-hint">
        {{ $currentType === 'fixed' ? 'مبلغ ثابت به تومان؛ موقع ذخیره به ریال تبدیل می‌شود (×۱۰).' : 'عدد بین ۰ تا ۱۰۰؛ مثلاً ۲۰ یعنی ۲۰٪ تخفیف.' }}
      </div>
    </div>

    <div class="col-12 col-md-4">
      <label for="discount-max-amount" class="form-label small text-muted mb-1">سقف مبلغ تخفیف (اختیاری — تومان)</label>
      <input type="text"
             id="discount-max-amount"
             name="max_discount_amount"
             value="{{ old('max_discount_amount', $displayNumber($maxDiscountDefault)) }}"
             class="form-control @error('max_discount_amount') is-invalid @enderror"
             inputmode="decimal"
             dir="ltr"
             placeholder="مثلاً 200000">
      @error('max_discount_amount')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">برای تخفیف درصدی؛ سقف ریالی تخفیف را محدود می‌کند.</div>
    </div>

    <div class="col-12 col-md-4">
      <label for="discount-min-order" class="form-label small text-muted mb-1">حداقل مبلغ سفارش (اختیاری — تومان)</label>
      <input type="text"
             id="discount-min-order"
             name="min_order_amount"
             value="{{ old('min_order_amount', $displayNumber($minOrderDefault)) }}"
             class="form-control @error('min_order_amount') is-invalid @enderror"
             inputmode="decimal"
             dir="ltr"
             placeholder="مثلاً 500000">
      @error('min_order_amount')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">زیر این مبلغ، تخفیف اعمال نمی‌شود.</div>
    </div>

    <div class="col-12 col-md-4">
      <label for="discount-is-active" class="form-label small text-muted mb-1 d-block">وضعیت</label>
      <input type="hidden" name="is_active" value="0">
      <div class="form-check form-switch">
        <input type="checkbox"
               id="discount-is-active"
               name="is_active"
               value="1"
               class="form-check-input @error('is_active') is-invalid @enderror"
               @checked($isActiveChecked)>
        <label for="discount-is-active" class="form-check-label small">فعال باشد (در صورت فعال نبودن در محاسبهٔ قیمت استفاده نمی‌شود)</label>
      </div>
      @error('is_active')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="discount-service-category" class="form-label small text-muted mb-1">دستهٔ خدمت (اختیاری)</label>
      <select id="discount-service-category" name="service_category_id" class="form-select @error('service_category_id') is-invalid @enderror">
        <option value="">همهٔ دسته‌ها</option>
        @foreach($categories as $category)
          <option value="{{ $category->id }}" @selected($currentCategory === (string) $category->id)>{{ $category->name }}</option>
        @endforeach
      </select>
      @error('service_category_id')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="discount-service" class="form-label small text-muted mb-1">خدمت (اختیاری — برای «خدمت خاص» الزامی)</label>
      <select id="discount-service" name="service_id" class="form-select @error('service_id') is-invalid @enderror">
        <option value="">همهٔ خدمات</option>
        @foreach($services as $service)
          <option value="{{ $service->id }}"
                  data-category="{{ $service->service_category_id ?? '' }}"
                  @selected($currentService === (string) $service->id)>
            {{ $service->name }}@if($service->code) ({{ $service->code }})@endif
          </option>
        @endforeach
      </select>
      @error('service_id')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">با انتخاب دسته، فهرست خدمات به همان دسته محدود می‌شود.</div>
    </div>

    <div class="col-12 col-md-4">
      <label for="discount-starts-at-jalali" class="form-label small text-muted mb-1">شروع اعتبار — شمسی (اختیاری)</label>
      <input type="text"
             id="discount-starts-at-jalali"
             name="starts_at_jalali"
             value="{{ $startsJalali }}"
             class="form-control jalali-picker-input @error('starts_at') is-invalid @enderror @error('starts_at_jalali') is-invalid @enderror"
             data-jalali-picker
             data-target="#discount-starts-at"
             autocomplete="off"
             placeholder="۱۴۰۵/۱۰/۱۱">
      <input type="hidden" id="discount-starts-at" name="starts_at" value="{{ $startsGregorian }}">
      @error('starts_at')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      @error('starts_at_jalali')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">خالی = از همین حالا. سرور هر دو قالب شمسی و میلادی را می‌پذیرد.</div>
    </div>

    <div class="col-12 col-md-4">
      <label for="discount-ends-at-jalali" class="form-label small text-muted mb-1">پایان اعتبار — شمسی (اختیاری)</label>
      <input type="text"
             id="discount-ends-at-jalali"
             name="ends_at_jalali"
             value="{{ $endsJalali }}"
             class="form-control jalali-picker-input @error('ends_at') is-invalid @enderror @error('ends_at_jalali') is-invalid @enderror"
             data-jalali-picker
             data-target="#discount-ends-at"
             autocomplete="off"
             placeholder="۱۴۰۵/۱۲/۲۹">
      <input type="hidden" id="discount-ends-at" name="ends_at" value="{{ $endsGregorian }}">
      @error('ends_at')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      @error('ends_at_jalali')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
      <div class="form-text">خالی = بدون تاریخ انقضا. کل روزِ انتخاب‌شده معتبر است.</div>
    </div>

    <div class="col-6 col-md-2">
      <label for="discount-usage-limit" class="form-label small text-muted mb-1">سقف کل استفاده</label>
      <input type="text"
             id="discount-usage-limit"
             name="usage_limit"
             value="{{ old('usage_limit', $discount->usage_limit) }}"
             class="form-control @error('usage_limit') is-invalid @enderror"
             inputmode="numeric"
             dir="ltr"
             placeholder="نامحدود">
      @error('usage_limit')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-6 col-md-2">
      <label for="discount-per-patient-limit" class="form-label small text-muted mb-1">سقف هر بیمار</label>
      <input type="text"
             id="discount-per-patient-limit"
             name="per_patient_limit"
             value="{{ old('per_patient_limit', $discount->per_patient_limit) }}"
             class="form-control @error('per_patient_limit') is-invalid @enderror"
             inputmode="numeric"
             dir="ltr"
             placeholder="نامحدود">
      @error('per_patient_limit')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>
  </div>

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-taban-primary">{{ $isEdit ? 'ذخیره تغییرات' : 'ثبت تخفیف' }}</button>
    <a href="{{ route('admin.discounts.index') }}" class="btn btn-taban-soft">انصراف</a>
  </div>
</form>

<script>
  (function () {
    var typeSelect = document.getElementById('discount-type');
    var valueLabel = document.getElementById('discount-value-label');
    var valueInput = document.getElementById('discount-value');
    var valueHint = document.getElementById('discount-value-hint');

    function syncValueField() {
      if (!typeSelect || !valueLabel || !valueHint) {
        return;
      }

      var isFixed = typeSelect.value === 'fixed';

      valueLabel.textContent = isFixed
        ? 'مقدار تخفیف (تومان) — الزامی'
        : 'مقدار تخفیف (درصد ٪) — الزامی';

      valueHint.textContent = isFixed
        ? 'مبلغ ثابت به تومان؛ موقع ذخیره به ریال تبدیل می‌شود (×۱۰).'
        : 'عدد بین ۰ تا ۱۰۰؛ مثلاً ۲۰ یعنی ۲۰٪ تخفیف.';

      if (valueInput) {
        valueInput.setAttribute('placeholder', isFixed ? '50000' : '20');
      }
    }

    if (typeSelect) {
      typeSelect.addEventListener('change', syncValueField);
      syncValueField();
    }

    var categorySelect = document.getElementById('discount-service-category');
    var serviceSelect = document.getElementById('discount-service');

    function filterServices() {
      if (!categorySelect || !serviceSelect) {
        return;
      }

      var categoryId = categorySelect.value;
      var options = serviceSelect.options;
      var current = serviceSelect.value;
      var currentVisible = current === '';

      for (var i = 0; i < options.length; i++) {
        var option = options[i];

        if (option.value === '') {
          continue;
        }

        var optionCategory = option.getAttribute('data-category') || '';
        var visible = categoryId === '' || optionCategory === categoryId;

        option.hidden = !visible;
        option.disabled = !visible;

        if (visible && option.value === current) {
          currentVisible = true;
        }
      }

      if (!currentVisible) {
        serviceSelect.value = '';
      }
    }

    if (categorySelect && serviceSelect) {
      categorySelect.addEventListener('change', filterServices);
      filterServices();
    }
  }());
</script>
