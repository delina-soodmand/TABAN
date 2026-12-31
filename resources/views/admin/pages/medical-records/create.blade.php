@extends('admin.layouts.master')

@section('title', 'ثبت جواب جدید')
@section('page_title', 'ثبت جواب و پرونده پزشکی')
@section('page_subtitle', 'فایل‌ها فقط روی دیسک خصوصی (storage/app/private) با نام یکتا ذخیره می‌شوند')

@section('page_actions')
  <a href="{{ route('admin.medical-records.index') }}" class="btn btn-taban-soft">بازگشت به فهرست جواب‌ها</a>
@endsection

@section('content')
  @php
    $allowedLabel = implode(', ', $allowedExtensions);
    $maxMegabytes = (int) round($maxKilobytes / 1024);
  @endphp

  {{-- Step 1: choose patient --}}
  <div class="surface-card mb-3">
    <div class="surface-card-header">
      <h2 class="surface-card-title">۱. انتخاب بیمار</h2>
      @if($selectedPatient)
        <span class="status-pill status-ok">بیمار انتخاب شد</span>
      @endif
    </div>

    <form method="GET" action="{{ route('admin.medical-records.create') }}" class="row g-2 align-items-end">
      <div class="col-12 col-md-8">
        <label for="patient-search" class="form-label small text-muted mb-1">جستجوی بیمار</label>
        <input type="text"
               id="patient-search"
               name="q"
               value="{{ $selectedPatient ? '' : $search }}"
               class="form-control"
               placeholder="نام، نام خانوادگی، موبایل، کد ملی یا شماره پرونده">
      </div>
      <div class="col-12 col-md-4">
        <button type="submit" class="btn btn-taban-soft w-100">جستجوی بیمار</button>
      </div>
    </form>

    @if($selectedPatient)
      <div class="border-top mt-3 pt-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <div class="fw-bold">{{ $selectedPatient->first_name }} {{ $selectedPatient->last_name }}</div>
          <div class="text-muted small">
            موبایل: <span dir="ltr">{{ $selectedPatient->phone }}</span>
            @if($selectedPatient->national_code)
              — کد ملی: <span dir="ltr">{{ $selectedPatient->national_code }}</span>
            @endif
            @if($selectedPatient->patient_code)
              — شماره پرونده: {{ $selectedPatient->patient_code }}
            @endif
          </div>
        </div>
        <div class="d-flex gap-2">
          <a href="{{ route('admin.patients.show', $selectedPatient) }}" class="btn btn-taban-soft btn-sm py-1 px-2">پرونده بیمار</a>
          <a href="{{ route('admin.medical-records.create') }}" class="btn btn-taban-soft btn-sm py-1 px-2">تغییر بیمار</a>
        </div>
      </div>
    @elseif($search !== '')
      <div class="border-top mt-3 pt-3">
        @forelse($patientResults as $patient)
          <div class="d-flex align-items-center justify-content-between gap-2 py-2 border-bottom">
            <div>
              <div class="fw-semibold small">{{ $patient->first_name }} {{ $patient->last_name }}</div>
              <div class="text-muted" style="font-size: 11.5px;">
                <span dir="ltr">{{ $patient->phone }}</span>
                @if($patient->national_code)
                  — کد ملی <span dir="ltr">{{ $patient->national_code }}</span>
                @endif
                @if($patient->patient_code)
                  — پرونده {{ $patient->patient_code }}
                @endif
              </div>
            </div>
            <a href="{{ route('admin.medical-records.create', ['patient_id' => $patient->id]) }}" class="btn btn-taban-soft btn-sm py-1 px-2">انتخاب این بیمار</a>
          </div>
        @empty
          <div class="text-muted small">بیماری با این مشخصات پیدا نشد.</div>
        @endforelse
      </div>
    @else
      <div class="text-muted small mt-3">
        برای ثبت جواب، ابتدا بیمار را جستجو و انتخاب کنید.
      </div>
    @endif
  </div>

  {{-- Step 2: record + files --}}
  @if($selectedPatient)
    <form method="POST"
          action="{{ route('admin.medical-records.store') }}"
          enctype="multipart/form-data"
          class="surface-card">
      @csrf
      <input type="hidden" name="patient_id" value="{{ $selectedPatient->id }}">

      <div class="surface-card-header">
        <h2 class="surface-card-title">۲. اطلاعات جواب و فایل‌ها</h2>
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label for="record_type" class="form-label small text-muted mb-1">نوع پرونده (الزامی)</label>
          <select id="record_type" name="record_type" class="form-select" required>
            @foreach($recordTypes as $value => $label)
              <option value="{{ $value }}" @selected(old('record_type', 'report') === $value)>{{ $label }}</option>
            @endforeach
          </select>
          @error('record_type')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-4">
          <label for="appointment_id" class="form-label small text-muted mb-1">نوبت مرتبط (اختیاری)</label>
          <select id="appointment_id" name="appointment_id" class="form-select">
            <option value="">بدون نوبت مرتبط</option>
            @foreach($appointmentOptions as $option)
              <option value="{{ $option->id }}" @selected((string) old('appointment_id') === (string) $option->id)>
                {{ $option->booking_code }} — {{ function_exists('verta') && $option->starts_at ? verta($option->starts_at)->format('Y/m/d') : ($option->starts_at?->format('Y-m-d') ?? '') }}
              </option>
            @endforeach
          </select>
          @error('appointment_id')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-4">
          <label for="recorded_at" class="form-label small text-muted mb-1">تاریخ ثبت (خالی = الان)</label>
          <input type="text"
                 id="recorded_at"
                 name="recorded_at"
                 value="{{ old('recorded_at') }}"
                 class="form-control"
                 dir="ltr"
                 placeholder="2026-12-31">
          @error('recorded_at')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12">
          <label for="title" class="form-label small text-muted mb-1">عنوان جواب (الزامی)</label>
          <input type="text"
                 id="title"
                 name="title"
                 value="{{ old('title') }}"
                 class="form-control @error('title') is-invalid @enderror"
                 maxlength="190"
                 placeholder="مثلاً MRI Brain without contrast — گزارش نهایی"
                 required>
          @error('title')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12">
          <label for="content" class="form-label small text-muted mb-1">متن گزارش (اختیاری)</label>
          <textarea id="content"
                    name="content"
                    rows="5"
                    class="form-control @error('content') is-invalid @enderror"
                    maxlength="20000"
                    placeholder="متن گزارش پزشکی یا توضیحات فنی">{{ old('content') }}</textarea>
          @error('content')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12">
          <label for="files" class="form-label small text-muted mb-1">فایل‌های جواب (حداقل یک فایل)</label>
          <input type="file"
                 id="files"
                 name="files[]"
                 class="form-control @error('files') is-invalid @enderror"
                 multiple
                 accept=".pdf,.jpg,.jpeg,.png,.webp,.dcm"
                 required>
          @error('files')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
          @error('files.*')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
          <div class="text-muted mt-1" style="font-size: 11.5px; line-height: 1.9;">
            پسوندهای مجاز: {{ $allowedLabel }} — حجم هر فایل حداکثر {{ $maxMegabytes }} مگابایت — حداکثر ۱۰ فایل در هر بار.
            نوع واقعی فایل (MIME) سمت سرور بررسی می‌شود و فایل‌ها با نام تصادفی فقط روی دیسک خصوصی ذخیره می‌شوند.
          </div>
        </div>
      </div>

      <div class="alert alert-light border rounded-4 mt-3 mb-3 small">
        جواب بعد از ثبت، به‌صورت «منتشرنشده» ذخیره می‌شود. انتشار برای بیمار فقط از صفحهٔ جزئیات جواب و با مجوز
        <span dir="ltr">imaging_results.publish</span> انجام می‌شود.
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary">ثبت جواب و آپلود فایل‌ها</button>
        <a href="{{ route('admin.medical-records.index') }}" class="btn btn-taban-soft">انصراف</a>
      </div>
    </form>
  @endif
@endsection
