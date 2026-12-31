@extends('admin.layouts.master')

@section('title', 'ثبت پرداخت حضوری')
@section('page_title', 'ثبت پرداخت حضوری')
@section('page_subtitle', 'پرداخت POS، نقدی یا کارت‌به‌کارت — مبلغ به تومان گرفته و در دیتابیس به ریال ذخیره می‌شود')

@section('page_actions')
  <a href="{{ route('admin.payments.index') }}" class="btn btn-taban-soft">بازگشت به فهرست پرداخت‌ها</a>
@endsection

@section('content')
  {{-- Step 1: find the appointment --}}
  <div class="surface-card mb-3">
    <div class="surface-card-header">
      <h2 class="surface-card-title">۱. انتخاب نوبت</h2>
      @if($appointment)
        <span class="status-pill status-ok">نوبت پیدا شد</span>
      @endif
    </div>

    <form method="GET" action="{{ route('admin.payments.create') }}" class="row g-2 align-items-end">
      <div class="col-12 col-md-8">
        <label for="booking-code" class="form-label small text-muted mb-1">کد نوبت (booking_code)</label>
        <input type="text"
               id="booking-code"
               name="booking_code"
               value="{{ $appointment ? '' : $bookingCode }}"
               class="form-control"
               dir="ltr"
               placeholder="مثلاً TBN-2026-000123">
      </div>
      <div class="col-12 col-md-4">
        <button type="submit" class="btn btn-taban-soft w-100">جستجوی نوبت</button>
      </div>
    </form>

    @if($appointment)
      @php
        $patient = $appointment->patient;
        $service = $appointment->service;
        $finalPriceToman = (int) round(((float) ($appointment->final_price_snapshot ?: $appointment->service_price_snapshot)) / 10);
      @endphp
      <div class="border-top mt-3 pt-3 row g-3">
        <div class="col-12 col-md-4">
          <div class="text-muted small mb-1">بیمار</div>
          <div class="fw-bold">{{ $patient->first_name ?? '—' }} {{ $patient->last_name ?? '' }}</div>
          <div class="text-muted small" dir="ltr">{{ $patient->phone ?? '' }}</div>
        </div>
        <div class="col-6 col-md-4">
          <div class="text-muted small mb-1">خدمت</div>
          <div>{{ $service->name ?? '—' }}</div>
          <div class="text-muted small">{{ $appointment->booking_code }}</div>
        </div>
        <div class="col-6 col-md-4">
          <div class="text-muted small mb-1">مبلغ نهایی / مانده</div>
          <div>{{ number_format($finalPriceToman) }} تومان</div>
          <div class="text-muted small">مانده ≈ {{ number_format($remainingToman) }} تومان</div>
        </div>
      </div>
    @elseif($bookingCode !== '')
      <div class="alert alert-warning rounded-4 border-0 mt-3 mb-0 py-2 px-3 small">
        نوبتی با کد «{{ $bookingCode }}» پیدا نشد. کد نوبت را از صفحهٔ «نوبت‌ها و صف پذیرش» بررسی کنید.
      </div>
    @else
      <div class="text-muted small mt-3">
        برای ثبت پرداخت، ابتدا کد نوبت را وارد و نوبت را پیدا کنید.
      </div>
    @endif
  </div>

  {{-- Step 2: payment form --}}
  @if($appointment)
    <form method="POST" action="{{ route('admin.payments.store') }}" class="surface-card">
      @csrf
      <input type="hidden" name="appointment_id" value="{{ $appointment->id }}">
      <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

      <div class="surface-card-header">
        <h2 class="surface-card-title">۲. اطلاعات پرداخت</h2>
      </div>

      <div class="row g-3">
        <div class="col-12 col-md-3">
          <label for="amount_toman" class="form-label small text-muted mb-1">مبلغ (تومان) — الزامی</label>
          <input type="text"
                 id="amount_toman"
                 name="amount_toman"
                 value="{{ old('amount_toman', $remainingToman > 0 ? $remainingToman : '') }}"
                 class="form-control @error('amount_toman') is-invalid @enderror"
                 dir="ltr"
                 inputmode="numeric"
                 required>
          @error('amount_toman')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
          <div class="text-muted mt-1" style="font-size: 11.5px;">
            در دیتابیس به ریال (مبلغ × ۱۰) ذخیره می‌شود.
          </div>
        </div>

        <div class="col-12 col-md-3">
          <label for="payment_method" class="form-label small text-muted mb-1">روش پرداخت — الزامی</label>
          <select id="payment_method" name="payment_method" class="form-select @error('payment_method') is-invalid @enderror" required>
            @foreach($methodLabels as $value => $label)
              <option value="{{ $value }}" @selected(old('payment_method', 'pos') === $value)>{{ $label }}</option>
            @endforeach
          </select>
          @error('payment_method')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-3">
          <label for="type" class="form-label small text-muted mb-1">نوع پرداخت — الزامی</label>
          <select id="type" name="type" class="form-select @error('type') is-invalid @enderror" required>
            @foreach($typeLabels as $value => $label)
              <option value="{{ $value }}" @selected(old('type', 'full') === $value)>{{ $label }}</option>
            @endforeach
          </select>
          @error('type')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-3">
          <label for="paid_at" class="form-label small text-muted mb-1">تاریخ پرداخت (خالی = الان)</label>
          <input type="text"
                 id="paid_at"
                 name="paid_at"
                 value="{{ old('paid_at') }}"
                 class="form-control @error('paid_at') is-invalid @enderror"
                 dir="ltr"
                 placeholder="{{ now()->format('Y-m-d') }}">
          @error('paid_at')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>

        <div class="col-12 col-md-6">
          <label for="ref_id" class="form-label small text-muted mb-1">شماره پیگیری / مرجع تراکنش (اختیاری)</label>
          <input type="text"
                 id="ref_id"
                 name="ref_id"
                 value="{{ old('ref_id') }}"
                 class="form-control @error('ref_id') is-invalid @enderror"
                 dir="ltr"
                 maxlength="100"
                 placeholder="شماره رسید POS یا پیگیری کارت‌به‌کارت">
          @error('ref_id')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </div>
      </div>

      <div class="alert alert-light border rounded-4 mt-3 mb-3 small">
        با ثبت این فرم، یک ردیف پرداخت با وضعیت «پرداخت شده» ساخته می‌شود و در لاگ حسابرسی ثبت می‌گردد.
        شناسهٔ یکتای این فرم جلوی ثبت دوباره با دوبار کلیک را می‌گیرد.
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary">ثبت پرداخت</button>
        <a href="{{ route('admin.appointments.show', $appointment) }}" class="btn btn-taban-soft">مشاهده نوبت</a>
      </div>
    </form>
  @endif
@endsection
