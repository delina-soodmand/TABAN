{{-- Shared DoctorProfile fields. Expects: $doctorProfile (DoctorProfile). --}}
<div class="row g-3">
  <div class="col-12 col-md-4">
    <label for="specialty" class="form-label small text-muted mb-1">تخصص</label>
    <input type="text"
           id="specialty"
           name="specialty"
           value="{{ old('specialty', $doctorProfile->specialty) }}"
           class="form-control @error('specialty') is-invalid @enderror"
           maxlength="190"
           placeholder="مثلاً رادیولوژی">
    @error('specialty')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror
  </div>

  <div class="col-12 col-md-4">
    <label for="degree" class="form-label small text-muted mb-1">مدرک</label>
    <input type="text"
           id="degree"
           name="degree"
           value="{{ old('degree', $doctorProfile->degree) }}"
           class="form-control @error('degree') is-invalid @enderror"
           maxlength="190"
           placeholder="مثلاً فلوشیپ رادیولوژی / بورد تخصصی">
    @error('degree')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror
  </div>

  <div class="col-12 col-md-4">
    <label for="medical_council_code" class="form-label small text-muted mb-1">کد نظام پزشکی</label>
    <input type="text"
           id="medical_council_code"
           name="medical_council_code"
           value="{{ old('medical_council_code', $doctorProfile->medical_council_code) }}"
           class="form-control @error('medical_council_code') is-invalid @enderror"
           maxlength="50"
           dir="ltr"
           placeholder="مثلاً 123456">
    @error('medical_council_code')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror
    <div class="text-muted mt-1" style="font-size: 11.5px;">
      کد نظام پزشکی یکتاست؛ اگر خالی بماند محدودیتی ندارد.
    </div>
  </div>

  <div class="col-12">
    <label for="bio" class="form-label small text-muted mb-1">بیوگرافی / توضیحات پزشک</label>
    <textarea id="bio"
              name="bio"
              rows="3"
              class="form-control @error('bio') is-invalid @enderror"
              maxlength="2000"
              placeholder="سوابق، تحصیلات، حوزهٔ تخصصی و ...">{{ old('bio', $doctorProfile->bio) }}</textarea>
    @error('bio')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror
  </div>

  <div class="col-12">
    <input type="hidden" name="is_bookable" value="0">
    <div class="form-check">
      <input type="checkbox"
             class="form-check-input"
             id="is_bookable"
             name="is_bookable"
             value="1"
             @checked((bool) old('is_bookable', $doctorProfile->is_bookable ?? true))>
      <label class="form-check-label small" for="is_bookable">
        این پزشک قابل رزرو باشد (بیماران بتوانند برای او نوبت آنلاین بگیرند)
      </label>
    </div>
    @error('is_bookable')
      <div class="text-danger small mt-1">{{ $message }}</div>
    @enderror
  </div>
</div>
