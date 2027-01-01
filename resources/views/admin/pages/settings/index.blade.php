@extends('admin.layouts.master')

@section('title', 'تنظیمات کلینیک')
@section('page_title', 'تنظیمات کلینیک')
@section('page_subtitle', 'تنظیمات کلیدی سامانه (clinic_settings) — تخفیف رزرو آنلاین، مدت نگهداری نوبت، نام کلینیک و واحد پول')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $valueOf = function (string $key, string $default = '') use ($settings): string {
      $setting = $settings->get($key);

      return $setting !== null && $setting->value !== null ? (string) $setting->value : $default;
    };
  @endphp

  <form method="POST" action="{{ route('admin.settings.update') }}" class="surface-card mb-3">
    @csrf
    @method('PATCH')

    <div class="surface-card-header">
      <h2 class="surface-card-title">تنظیمات قابل ویرایش</h2>
    </div>

    <div class="row g-3">
      <div class="col-12 col-md-6">
        <label for="clinic_name" class="form-label small text-muted mb-1">نام کلینیک (الزامی)</label>
        <input type="text"
               id="clinic_name"
               name="clinic_name"
               value="{{ old('clinic_name', $valueOf('clinic_name', 'مرکز تصویربرداری پزشکی تابان')) }}"
               class="form-control @error('clinic_name') is-invalid @enderror"
               maxlength="190"
               required>
        @error('clinic_name')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-3">
        <label for="online_booking_discount_percent" class="form-label small text-muted mb-1">تخفیف رزرو آنلاین (٪)</label>
        <input type="text"
               id="online_booking_discount_percent"
               name="online_booking_discount_percent"
               value="{{ old('online_booking_discount_percent', $valueOf('online_booking_discount_percent', '20')) }}"
               class="form-control @error('online_booking_discount_percent') is-invalid @enderror"
               dir="ltr"
               inputmode="decimal"
               required>
        @error('online_booking_discount_percent')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          اگر برای خدمتی تخفیف اختصاصی تعریف نشده باشد، همین درصد اعمال می‌شود.
        </div>
      </div>

      <div class="col-6 col-md-3">
        <label for="booking_hold_minutes" class="form-label small text-muted mb-1">مدت نگهداری نوبت (دقیقه)</label>
        <input type="number"
               id="booking_hold_minutes"
               name="booking_hold_minutes"
               value="{{ old('booking_hold_minutes', $valueOf('booking_hold_minutes', '15')) }}"
               class="form-control @error('booking_hold_minutes') is-invalid @enderror"
               dir="ltr"
               min="1"
               max="240"
               required>
        @error('booking_hold_minutes')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          نوبت رزرو آنلاین پرداخت‌نشده بعد از این مدت آزاد می‌شود.
        </div>
      </div>

      <div class="col-12 col-md-3">
        <label for="default_currency" class="form-label small text-muted mb-1">واحد پول پیش‌فرض</label>
        <select id="default_currency" name="default_currency" class="form-select @error('default_currency') is-invalid @enderror" required>
          <option value="IRR" @selected(old('default_currency', $valueOf('default_currency', 'IRR')) === 'IRR')>ریال ایران (IRR)</option>
        </select>
        @error('default_currency')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          مبالغ در دیتابیس به ریال ذخیره می‌شوند و در پنل به تومان نمایش داده می‌شوند.
        </div>
      </div>

      <div class="col-12"><hr class="my-2"></div>

      <div class="col-12 col-md-4">
        <input type="hidden" name="show_service_prices_to_patients" value="0">
        <div class="form-check mt-2">
          <input type="checkbox"
                 class="form-check-input"
                 id="show_service_prices_to_patients"
                 name="show_service_prices_to_patients"
                 value="1"
                 @checked((string) old('show_service_prices_to_patients', $valueOf('show_service_prices_to_patients', '0')) === '1')>
          <label class="form-check-label fw-semibold" for="show_service_prices_to_patients">
            نمایش قیمت کامل خدمات به بیماران
          </label>
        </div>
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          خاموش (پیش‌فرض واقعی کلینیک) = بیمار فقط «بیعانهٔ رزرو نوبت» را می‌بیند و قیمت کامل خدمت، تخفیف ۲۰٪ و ریز محاسبه بیمه پنهان است.
        </div>
      </div>

      <div class="col-12 col-md-4">
        <label for="payment_mode" class="form-label small text-muted mb-1">حالت پرداخت آنلاین (payment_mode)</label>
        <select id="payment_mode" name="payment_mode" class="form-select @error('payment_mode') is-invalid @enderror">
          @foreach($paymentModes ?? ['deposit_only' => 'فقط بیعانه', 'full_price' => 'مبلغ کامل'] as $modeValue => $modeLabel)
            <option value="{{ $modeValue }}" @selected(old('payment_mode', $valueOf('payment_mode', 'deposit_only')) === $modeValue)>{{ $modeLabel }}</option>
          @endforeach
        </select>
        @error('payment_mode')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          در حالت deposit_only بیمار آنلاین دقیقاً «بیعانه» (services.deposit_amount) را پرداخت می‌کند و تخفیف رزرو آنلاین محاسبه نمی‌شود.
        </div>
      </div>

      <div class="col-12 col-md-4">
        <input type="hidden" name="allow_patient_cancellation" value="0">
        <div class="form-check mt-2">
          <input type="checkbox"
                 class="form-check-input"
                 id="allow_patient_cancellation"
                 name="allow_patient_cancellation"
                 value="1"
                 @checked((string) old('allow_patient_cancellation', $valueOf('allow_patient_cancellation', '0')) === '1')>
          <label class="form-check-label fw-semibold" for="allow_patient_cancellation">
            امکان لغو آنلاین نوبت و استرداد وجه توسط بیمار
          </label>
        </div>
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          خاموش (پیش‌فرض واقعی کلینیک) = دکمهٔ لغو آنلاین پنهان است و لغو/استرداد فقط از طریق پذیرش انجام می‌شود.
        </div>
      </div>

      <div class="col-6 col-md-3">
        <label for="record_download_expiry_days" class="form-label small text-muted mb-1">مهلت دانلود جواب‌ها (روز)</label>
        <input type="number"
               id="record_download_expiry_days"
               name="record_download_expiry_days"
               value="{{ old('record_download_expiry_days', $valueOf('record_download_expiry_days', '7')) }}"
               class="form-control @error('record_download_expiry_days') is-invalid @enderror"
               dir="ltr"
               min="1"
               max="90"
               required>
        @error('record_download_expiry_days')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          مدت زمانی که بیمار پس از انتشار جواب می‌تواند فایل‌ها را دانلود کند (پیش‌فرض ۷ روز).
        </div>
      </div>

      <div class="col-6 col-md-3">
        <label for="emergency_slots_per_day" class="form-label small text-muted mb-1">ظرفیت اورژانسی روزانه</label>
        <input type="number"
               id="emergency_slots_per_day"
               name="emergency_slots_per_day"
               value="{{ old('emergency_slots_per_day', $valueOf('emergency_slots_per_day', '2')) }}"
               class="form-control @error('emergency_slots_per_day') is-invalid @enderror"
               dir="ltr"
               min="0"
               max="100"
               required>
        @error('emergency_slots_per_day')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="text-muted mt-1" style="font-size: 11.5px;">
          تعداد نوبت‌های اورژانسی/فوری که پذیرش می‌تواند در روز ثبت کند (پیش‌فرض ۲).
        </div>
      </div>
    </div>

    <div class="d-flex gap-2 mt-4">
      <button type="submit" class="btn btn-taban-primary">ذخیره تنظیمات</button>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">همهٔ رکوردهای clinic_settings ({{ $settings->count() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>کلید</th>
            <th>مقدار</th>
            <th>نوع</th>
            <th>عمومی؟</th>
            <th>آخرین تغییر</th>
          </tr>
        </thead>
        <tbody>
          @forelse($settings as $setting)
            <tr>
              <td dir="ltr">
                <span class="fw-semibold">{{ $setting->key }}</span>
                @if(in_array($setting->key, $editableKeys, true))
                  <span class="status-pill status-info" style="margin-inline-start: 6px;">قابل ویرایش</span>
                @endif
              </td>
              <td dir="ltr">{{ \Illuminate\Support\Str::limit((string) ($setting->value ?? ''), 120) }}</td>
              <td dir="ltr"><small>{{ $setting->type }}</small></td>
              <td>
                @if($setting->is_public)
                  <span class="status-pill status-ok">عمومی</span>
                @else
                  <span class="status-pill status-neutral">محرمانه</span>
                @endif
              </td>
              <td>{{ $formatDate($setting->updated_at) }}</td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="5" class="text-center text-muted py-4">
                جدول تنظیمات خالی است؛ سیدر ClinicSettingSeeder را اجرا کن.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
