@extends('admin.layouts.master')

@section('title', 'افزودن خدمت جدید')
@section('page_title', 'افزودن خدمت جدید')
@section('page_subtitle', 'تعریف خدمت تازه با قیمت (تومان)، بیعانه، مدت، تخفیف آنلاین، تنظیمات رزرو و دستگاه‌های مرتبط')

@section('page_actions')
  <a href="{{ route('admin.services.index') }}" class="btn btn-taban-soft">بازگشت به فهرست خدمات</a>
@endsection

@section('content')
  @php
    $selectedDeviceIds = array_map('intval', (array) old('devices', []));
  @endphp

  <form method="POST" action="{{ route('admin.services.store') }}" class="surface-card">
    @csrf

    <div class="surface-card-header">
      <h2 class="surface-card-title">اطلاعات اصلی خدمت</h2>
    </div>

    <div class="row g-3">
      <div class="col-12 col-md-5">
        <label for="name" class="form-label small text-muted mb-1">نام خدمت (الزامی)</label>
        <input type="text"
               id="name"
               name="name"
               value="{{ old('name') }}"
               class="form-control @error('name') is-invalid @enderror"
               maxlength="190"
               placeholder="مثلاً MRI مغز با کنتراست"
               required>
        @error('name')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-3">
        <label for="code" class="form-label small text-muted mb-1">کد خدمت (یکتا — حروف انگلیسی/عدد/خط تیره)</label>
        <input type="text"
               id="code"
               name="code"
               value="{{ old('code') }}"
               class="form-control @error('code') is-invalid @enderror"
               dir="ltr"
               maxlength="64"
               placeholder="MRI-BRAIN-C"
               required>
        @error('code')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-4">
        <label for="service_category_id" class="form-label small text-muted mb-1">دسته خدمت</label>
        <select id="service_category_id"
                name="service_category_id"
                class="form-select @error('service_category_id') is-invalid @enderror">
          <option value="">بدون دسته</option>
          @foreach($categories as $category)
            <option value="{{ $category->id }}" @selected((string) old('service_category_id') === (string) $category->id)>
              {{ $category->name }}@if(! $category->is_active) (غیرفعال)@endif
            </option>
          @endforeach
        </select>
        @error('service_category_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-3">
        <label for="duration_minutes" class="form-label small text-muted mb-1">مدت خدمت (دقیقه — ۵ تا ۶۰۰)</label>
        <input type="number"
               id="duration_minutes"
               name="duration_minutes"
               value="{{ old('duration_minutes', 30) }}"
               class="form-control"
               min="5"
               max="600"
               dir="ltr"
               required>
      </div>

      <div class="col-6 col-md-3">
        <label for="price_toman" class="form-label small text-muted mb-1">قیمت (تومان)</label>
        <input type="text"
               id="price_toman"
               name="price_toman"
               value="{{ old('price_toman', 0) }}"
               class="form-control"
               dir="ltr"
               inputmode="numeric"
               required>
      </div>

      <div class="col-6 col-md-3">
        <label for="deposit_toman" class="form-label small text-muted mb-1">بیعانه (تومان)</label>
        <input type="text"
               id="deposit_toman"
               name="deposit_toman"
               value="{{ old('deposit_toman', 0) }}"
               class="form-control"
               dir="ltr"
               inputmode="numeric"
               required>
      </div>

      <div class="col-6 col-md-3">
        <label for="online_discount_percent" class="form-label small text-muted mb-1">تخفیف آنلاین (٪) — خالی = پیش‌فرض کلینیک</label>
        <input type="text"
               id="online_discount_percent"
               name="online_discount_percent"
               value="{{ old('online_discount_percent') }}"
               class="form-control"
               dir="ltr"
               inputmode="decimal"
               placeholder="پیش‌فرض کلینیک">
      </div>
    </div>

    <div class="surface-card-header pt-4">
      <h2 class="surface-card-title">تنظیمات زمان‌بندی و ظرفیت</h2>
    </div>

    <div class="row g-3">
      <div class="col-6 col-md-3">
        <label for="buffer_before_minutes" class="form-label small text-muted mb-1">بافر قبل از نوبت (دقیقه)</label>
        <input type="number"
               id="buffer_before_minutes"
               name="buffer_before_minutes"
               value="{{ old('buffer_before_minutes', 0) }}"
               class="form-control"
               min="0"
               max="240"
               dir="ltr">
      </div>

      <div class="col-6 col-md-3">
        <label for="buffer_after_minutes" class="form-label small text-muted mb-1">بافر بعد از نوبت (دقیقه)</label>
        <input type="number"
               id="buffer_after_minutes"
               name="buffer_after_minutes"
               value="{{ old('buffer_after_minutes', 0) }}"
               class="form-control"
               min="0"
               max="240"
               dir="ltr">
      </div>

      <div class="col-6 col-md-3">
        <label for="capacity_per_slot" class="form-label small text-muted mb-1">ظرفیت هر اسلات</label>
        <input type="number"
               id="capacity_per_slot"
               name="capacity_per_slot"
               value="{{ old('capacity_per_slot', 1) }}"
               class="form-control"
               min="1"
               max="100"
               dir="ltr">
      </div>

      <div class="col-6 col-md-3">
        <label for="booking_lead_time_minutes" class="form-label small text-muted mb-1">مهلت رزرو (دقیقه قبل از نوبت)</label>
        <input type="number"
               id="booking_lead_time_minutes"
               name="booking_lead_time_minutes"
               value="{{ old('booking_lead_time_minutes', 0) }}"
               class="form-control"
               min="0"
               max="10080"
               dir="ltr">
      </div>

      <div class="col-6 col-md-3">
        <label for="cancellation_deadline_hours" class="form-label small text-muted mb-1">مهلت لغو (ساعت) — خالی = بدون محدودیت</label>
        <input type="number"
               id="cancellation_deadline_hours"
               name="cancellation_deadline_hours"
               value="{{ old('cancellation_deadline_hours') }}"
               class="form-control"
               min="1"
               max="720"
               dir="ltr">
      </div>
    </div>

    <div class="surface-card-header pt-4">
      <h2 class="surface-card-title">توضیحات و راهنمای بیمار</h2>
    </div>

    <div class="row g-3">
      <div class="col-12 col-md-6">
        <label for="description" class="form-label small text-muted mb-1">توضیحات خدمت</label>
        <textarea id="description"
                  name="description"
                  rows="3"
                  class="form-control"
                  maxlength="2000">{{ old('description') }}</textarea>
      </div>
      <div class="col-12 col-md-6">
        <label for="prep_instructions" class="form-label small text-muted mb-1">راهنمای آماده‌سازی بیمار (ناشتا، پروتز، کلیه و ...)</label>
        <textarea id="prep_instructions"
                  name="prep_instructions"
                  rows="3"
                  class="form-control"
                  maxlength="2000">{{ old('prep_instructions') }}</textarea>
      </div>
    </div>

    <div class="surface-card-header pt-4">
      <h2 class="surface-card-title">وضعیت‌ها و نیازمندی‌ها</h2>
    </div>

    <div class="row g-3">
      <div class="col-12 col-md-4 col-lg-3">
        <input type="hidden" name="is_active" value="0">
        <div class="form-check">
          <input type="checkbox"
                 class="form-check-input"
                 id="is_active"
                 name="is_active"
                 value="1"
                 @checked((bool) old('is_active', true))>
          <label class="form-check-label small" for="is_active">خدمت فعال است</label>
        </div>
      </div>

      <div class="col-12 col-md-4 col-lg-3">
        <input type="hidden" name="online_booking_enabled" value="0">
        <div class="form-check">
          <input type="checkbox"
                 class="form-check-input"
                 id="online_booking_enabled"
                 name="online_booking_enabled"
                 value="1"
                 @checked((bool) old('online_booking_enabled', true))>
          <label class="form-check-label small" for="online_booking_enabled">رزرو آنلاین فعال باشد</label>
        </div>
      </div>

      <div class="col-12 col-md-4 col-lg-2">
        <input type="hidden" name="requires_phone_call" value="0">
        <div class="form-check">
          <input type="checkbox"
                 class="form-check-input"
                 id="requires_phone_call"
                 name="requires_phone_call"
                 value="1"
                 @checked((bool) old('requires_phone_call', false))>
          <label class="form-check-label small" for="requires_phone_call">نیاز به تماس تلفنی</label>
        </div>
      </div>

      <div class="col-12 col-md-4 col-lg-2">
        <input type="hidden" name="requires_extra_info_form" value="0">
        <div class="form-check">
          <input type="checkbox"
                 class="form-check-input"
                 id="requires_extra_info_form"
                 name="requires_extra_info_form"
                 value="1"
                 @checked((bool) old('requires_extra_info_form', false))>
          <label class="form-check-label small" for="requires_extra_info_form">نیاز به فرم تکمیلی</label>
        </div>
      </div>

      <div class="col-12 col-md-4 col-lg-2">
        <input type="hidden" name="requires_referral" value="0">
        <div class="form-check">
          <input type="checkbox"
                 class="form-check-input"
                 id="requires_referral"
                 name="requires_referral"
                 value="1"
                 @checked((bool) old('requires_referral', false))>
          <label class="form-check-label small" for="requires_referral">نیاز به معرفی‌نامه</label>
        </div>
      </div>
    </div>

    @if(isset($devices) && $devices->isNotEmpty())
      <div class="surface-card-header pt-4">
        <h2 class="surface-card-title">دستگاه‌های مرتبط (اختیاری)</h2>
      </div>

      <div class="row g-2">
        @foreach($devices as $deviceOption)
          <div class="col-12 col-sm-6 col-lg-4">
            <div class="form-check">
              <input type="checkbox"
                     class="form-check-input"
                     id="device-{{ $deviceOption->id }}"
                     name="devices[]"
                     value="{{ $deviceOption->id }}"
                     @checked(in_array((int) $deviceOption->id, $selectedDeviceIds, true))>
              <label class="form-check-label small" for="device-{{ $deviceOption->id }}">
                {{ $deviceOption->name }}
                @if(! $deviceOption->is_active)
                  <span class="text-muted">(غیرفعال)</span>
                @endif
              </label>
            </div>
          </div>
        @endforeach
      </div>
      <div class="text-muted mt-2" style="font-size: 11.5px;">
        انتخاب دستگاه‌ها در جدول واسط <span dir="ltr">service_device</span> ذخیره می‌شود.
      </div>
    @endif

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button type="submit" class="btn btn-taban-primary">ثبت خدمت</button>
      <a href="{{ route('admin.services.index') }}" class="btn btn-taban-soft">انصراف</a>
    </div>
  </form>
@endsection
