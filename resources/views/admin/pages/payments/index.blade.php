@extends('admin.layouts.master')

@section('title', 'پرداخت‌ها و استرداد')
@section('page_title', 'پرداخت‌ها و استرداد')
@section('page_subtitle', 'ثبت پرداخت حضوری (POS / نقدی / کارت‌به‌کارت)، پیگیری پرداخت‌ها و مدیریت استردادها')

@section('page_actions')
  @php
    $staff = auth('staff')->user();
    $canRecord = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('payments.record');
  @endphp
  @if($canRecord)
    <a href="{{ route('admin.payments.create') }}" class="btn btn-taban-primary">+ ثبت پرداخت حضوری</a>
  @endif
  <a href="{{ route('admin.exports.payments', request()->query()) }}" class="btn btn-taban-soft">خروجی اکسل (CSV)</a>
@endsection

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $toToman = function ($amount, $currency = 'IRR') {
      $amount = (float) ($amount ?? 0);

      return strtoupper((string) ($currency ?? 'IRR')) === 'IRR'
        ? (int) round($amount / 10)
        : (int) round($amount);
    };
  @endphp

  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="دریافتی امروز (تومان)" :value="number_format($todayRevenueToman)" meta="جمع پرداخت‌های موفق امروز" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="استردادهای در انتظار" :value="$pendingRefunds" meta="نیازمند بررسی و پردازش" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="پرداخت‌های این فیلتر" :value="$payments->total()" meta="تعداد کل نتایج" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="واحد مبالغ" value="تومان" meta="ذخیره‌سازی در دیتابیس به ریال (IRR)" />
    </div>
  </div>

  {{-- Filters --}}
  <form method="GET" action="{{ route('admin.payments.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label class="form-label small text-muted mb-1" for="pay-q">جستجو</label>
        <input type="text"
               id="pay-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="کد نوبت، نام بیمار، شماره پیگیری">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="pay-status">وضعیت</label>
        <select id="pay-status" name="status" class="form-select">
          <option value="">همه</option>
          @foreach($statusLabels as $value => $label)
            <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="pay-method">روش پرداخت</label>
        <select id="pay-method" name="payment_method" class="form-select">
          <option value="">همه</option>
          @foreach($methodLabels as $value => $label)
            <option value="{{ $value }}" @selected($method === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="pay-from">از تاریخ (شمسی)</label>
        <input type="text"
               id="pay-from"
               value="{{ $dateFrom ? \App\Support\JalaliDate::toJalaliString($dateFrom, 'Y/m/d') : '' }}"
               class="form-control"
               data-jalali-picker
               data-target="#pay-date-from"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="pay-date-from" name="date_from" value="{{ $dateFrom }}">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="pay-to">تا تاریخ (شمسی)</label>
        <input type="text"
               id="pay-to"
               value="{{ $dateTo ? \App\Support\JalaliDate::toJalaliString($dateTo, 'Y/m/d') : '' }}"
               class="form-control"
               data-jalali-picker
               data-target="#pay-date-to"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="pay-date-to" name="date_to" value="{{ $dateTo }}">
      </div>
      <div class="col-12 col-md-1 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال</button>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>شناسه</th>
            <th>تاریخ پرداخت</th>
            <th>بیمار / نوبت</th>
            <th>مبلغ (تومان)</th>
            <th>روش</th>
            <th>نوع</th>
            <th>وضعیت</th>
            <th>استرداد</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($payments as $payment)
            @php
              $appointment = $payment->appointment;
              $patient = $appointment?->patient;
            @endphp
            <tr>
              <td class="fw-bold">#{{ $payment->id }}</td>
              <td>
                <div>{{ $formatDate($payment->paid_at ?? $payment->created_at, 'Y/m/d') }}</div>
                <small class="text-muted">{{ $formatDate($payment->paid_at ?? $payment->created_at, 'H:i') }}</small>
              </td>
              <td>
                <div>{{ $patient->first_name ?? '—' }} {{ $patient->last_name ?? '' }}</div>
                <small class="text-muted">
                  <span dir="ltr">{{ $appointment->booking_code ?? '' }}</span>
                </small>
              </td>
              <td class="fw-bold">{{ number_format($toToman($payment->amount, $payment->currency)) }}</td>
              <td>{{ $methodLabels[$payment->payment_method] ?? $payment->payment_method }}</td>
              <td>{{ $typeLabels[$payment->type] ?? $payment->type }}</td>
              <td><x-admin.status-badge :status="$payment->status" type="payment" /></td>
              <td>
                @if($payment->refunds_count > 0)
                  <span class="status-pill status-accent">{{ $payment->refunds_count }} مورد</span>
                @else
                  <span class="text-muted small">—</span>
                @endif
              </td>
              <td class="text-end">
                <a href="{{ route('admin.payments.show', $payment) }}" class="btn btn-taban-soft btn-sm py-1 px-2">جزئیات و استرداد</a>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="9" class="text-center text-muted py-5">
                پرداختی با این فیلتر پیدا نشد.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($payments, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $payments->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
