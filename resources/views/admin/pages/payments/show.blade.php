@extends('admin.layouts.master')

@section('title', 'پرداخت #' . $payment->id)
@section('page_title', 'جزئیات پرداخت #' . $payment->id)
@section('page_subtitle', 'پرداخت، وضعیت استردادها و ثبت استرداد جدید')

@section('page_actions')
  <a href="{{ route('admin.payments.receipt', $payment) }}" target="_blank" rel="noopener" class="btn btn-taban-primary">چاپ رسید</a>
  <a href="{{ route('admin.payments.index') }}" class="btn btn-taban-soft">بازگشت به فهرست پرداخت‌ها</a>
  @if($appointment)
    <a href="{{ route('admin.appointments.show', $appointment) }}" class="btn btn-taban-soft">مشاهده نوبت</a>
  @endif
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

      return (int) round(strtoupper((string) ($currency ?? 'IRR')) === 'IRR' ? $amount / 10 : $amount);
    };

    $paidToman = $toToman($payment->amount, $payment->currency);
    $processedToman = (int) floor($processedRial / 10);
    $pendingToman = (int) floor($pendingRial / 10);
  @endphp

  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="مبلغ پرداخت" :value="number_format($paidToman) . ' تومان'" :meta="'معادل ' . number_format((float) $payment->amount) . ' ریال'" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="استرداد انجام‌شده" :value="number_format($processedToman) . ' تومان'" meta="استردادهای پردازش‌شده" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="استرداد در انتظار" :value="number_format($pendingToman) . ' تومان'" meta="در انتظار پردازش" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="مانده قابل استرداد" :value="number_format($refundableToman) . ' تومان'" meta="مبلغ مجاز برای درخواست جدید" />
    </div>
  </div>

  <div class="row g-3">
    <div class="col-12 col-xl-5">
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">مشخصات پرداخت</h2>
          <x-admin.status-badge :status="$payment->status" type="payment" />
        </div>

        <div class="row g-3">
          <div class="col-6">
            <div class="text-muted small mb-1">شناسه پرداخت</div>
            <div class="fw-bold">#{{ $payment->id }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">تاریخ پرداخت</div>
            <div>{{ $formatDate($payment->paid_at ?? $payment->created_at) }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">روش پرداخت</div>
            <div>{{ $methodLabels[$payment->payment_method] ?? $payment->payment_method }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">نوع پرداخت</div>
            <div>{{ $typeLabels[$payment->type] ?? $payment->type }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">مبلغ</div>
            <div class="fw-bold">{{ number_format($paidToman) }} تومان</div>
            <div class="text-muted small">{{ number_format((float) $payment->amount) }} ریال</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">واحد پول</div>
            <div dir="ltr">{{ $payment->currency }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">شماره پیگیری / مرجع</div>
            <div dir="ltr">{{ $payment->ref_id ?: '—' }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">ثبت توسط</div>
            <div>{{ $payment->recorded_by_staff_user->name ?? '—' }}</div>
          </div>
          @if($payment->gateway)
            <div class="col-6">
              <div class="text-muted small mb-1">درگاه</div>
              <div dir="ltr">{{ $payment->gateway }}</div>
            </div>
          @endif
          @if($payment->gateway_transaction_id)
            <div class="col-6">
              <div class="text-muted small mb-1">شناسه تراکنش درگاه</div>
              <div dir="ltr">{{ $payment->gateway_transaction_id }}</div>
            </div>
          @endif
          @if($payment->authority)
            <div class="col-12">
              <div class="text-muted small mb-1">Authority</div>
              <div dir="ltr">{{ $payment->authority }}</div>
            </div>
          @endif
        </div>
      </div>

      <div class="surface-card">
        <div class="surface-card-header">
          <h2 class="surface-card-title">بیمار و نوبت</h2>
        </div>

        @if($appointment)
          <div class="row g-3">
            <div class="col-12">
              <div class="text-muted small mb-1">بیمار</div>
              @if($patient)
                <div class="fw-bold">{{ $patient->first_name }} {{ $patient->last_name }}</div>
                <div class="text-muted small" dir="ltr">{{ $patient->phone }}</div>
                @if($patient->national_code)
                  <div class="text-muted small" dir="ltr">{{ $patient->national_code }}</div>
                @endif
              @else
                <div>—</div>
              @endif
            </div>
            <div class="col-6">
              <div class="text-muted small mb-1">کد نوبت</div>
              <div dir="ltr">{{ $appointment->booking_code }}</div>
            </div>
            <div class="col-6">
              <div class="text-muted small mb-1">وضعیت نوبت</div>
              <div><x-admin.status-badge :status="$appointment->status" type="appointment" /></div>
            </div>
            <div class="col-6">
              <div class="text-muted small mb-1">خدمت</div>
              <div>{{ $appointment->service->name ?? '—' }}</div>
            </div>
            <div class="col-6">
              <div class="text-muted small mb-1">زمان نوبت</div>
              <div>{{ $formatDate($appointment->starts_at, 'Y/m/d H:i') }}</div>
            </div>
          </div>
        @else
          <div class="text-muted small">نوبت مرتبط با این پرداخت پیدا نشد.</div>
        @endif
      </div>
    </div>

    <div class="col-12 col-xl-7">
      <div class="surface-card mb-3 p-0 overflow-hidden">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">استردادهای این پرداخت ({{ $payment->refunds->count() }})</h2>
        </div>

        @forelse($payment->refunds as $refund)
          @php
            $refundStatus = $refund->status instanceof \BackedEnum ? $refund->status->value : (string) $refund->status;
          @endphp
          <div class="px-3 py-3 border-bottom">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
              <div>
                <div class="fw-bold">#{{ $refund->id }} — {{ number_format($toToman($refund->amount, $payment->currency)) }} تومان</div>
                <div class="text-muted small">دلیل: {{ $refund->reason ?: '—' }}</div>
                <div class="text-muted small">
                  ثبت: {{ $formatDate($refund->created_at) }}
                  @if($refund->processed_at)
                    — پردازش: {{ $formatDate($refund->processed_at) }}
                  @endif
                </div>
                @if($refund->gateway_refund_id)
                  <div class="text-muted small" dir="ltr">مرجع: {{ $refund->gateway_refund_id }}</div>
                @endif
              </div>
              <x-admin.status-badge :status="$refund->status" type="refund" />
            </div>

            @if($canManageRefunds && $refundStatus === 'pending')
              <form method="POST"
                    action="{{ route('admin.payments.refunds.update', $refund) }}"
                    class="d-flex flex-wrap gap-2 align-items-center mt-3">
                @csrf
                @method('PATCH')
                <input type="text"
                       name="gateway_refund_id"
                       value="{{ $refund->gateway_refund_id }}"
                       class="form-control form-control-sm"
                       style="max-width: 240px;"
                       dir="ltr"
                       maxlength="100"
                       placeholder="کد مرجع استرداد (اختیاری)">
                <button type="submit" name="status" value="processed" class="btn btn-taban-primary btn-sm py-1 px-2">
                  ثبت به عنوان انجام‌شده
                </button>
                <button type="submit" name="status" value="failed" class="btn btn-outline-danger btn-sm py-1 px-2">
                  ناموفق شد
                </button>
              </form>
            @endif
          </div>
        @empty
          <div class="text-muted small px-3 py-4">هنوز استردادی برای این پرداخت ثبت نشده است.</div>
        @endforelse
      </div>

      @if($canManageRefunds)
        <div class="surface-card">
          <div class="surface-card-header">
            <h2 class="surface-card-title">ثبت استرداد جدید</h2>
          </div>

          @if(! $refundableStatus)
            <div class="alert alert-light border rounded-4 mb-0 small">
              فقط برای پرداخت‌های «پرداخت شده» یا «استرداد جزئی» می‌توان استرداد ثبت کرد.
            </div>
          @elseif($refundableToman <= 0)
            <div class="alert alert-light border rounded-4 mb-0 small">
              کل مبلغ این پرداخت در استردادهای در انتظار یا انجام‌شده رزرو شده است؛ ماندهٔ قابل استردادی باقی نمانده.
            </div>
          @else
            <form method="POST" action="{{ route('admin.payments.refunds.store', $payment) }}">
              @csrf
              <input type="hidden" name="request_token" value="{{ $refundToken }}">

              <div class="row g-3">
                <div class="col-12 col-md-4">
                  <label for="refund-amount" class="form-label small text-muted mb-1">مبلغ استرداد (تومان) — الزامی</label>
                  <input type="text"
                         id="refund-amount"
                         name="amount_toman"
                         value="{{ old('amount_toman', $refundableToman) }}"
                         class="form-control @error('amount_toman') is-invalid @enderror"
                         dir="ltr"
                         inputmode="numeric"
                         required>
                  @error('amount_toman')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                  @enderror
                  <div class="text-muted mt-1" style="font-size: 11.5px;">
                    حداکثر {{ number_format($refundableToman) }} تومان
                  </div>
                </div>

                <div class="col-12 col-md-4">
                  <label for="refund-gateway-ref" class="form-label small text-muted mb-1">کد مرجع استرداد (اختیاری)</label>
                  <input type="text"
                         id="refund-gateway-ref"
                         name="gateway_refund_id"
                         value="{{ old('gateway_refund_id') }}"
                         class="form-control @error('gateway_refund_id') is-invalid @enderror"
                         dir="ltr"
                         maxlength="100">
                  @error('gateway_refund_id')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                  @enderror
                </div>

                <div class="col-12 col-md-4">
                  <label for="refund-reason" class="form-label small text-muted mb-1">دلیل استرداد — الزامی</label>
                  <input type="text"
                         id="refund-reason"
                         name="reason"
                         value="{{ old('reason') }}"
                         class="form-control @error('reason') is-invalid @enderror"
                         maxlength="255"
                         required>
                  @error('reason')
                    <div class="text-danger small mt-1">{{ $message }}</div>
                  @enderror
                </div>
              </div>

              <div class="alert alert-light border rounded-4 mt-3 mb-3 small">
                استرداد ابتدا با وضعیت «در انتظار» ثبت می‌شود؛ سپس از فهرست بالا آن را «انجام‌شده» یا «ناموفق» علامت بزنید.
                وضعیت پرداخت والد به‌صورت خودکار بازمحاسبه می‌شود (استرداد جزئی / مسترد شده).
              </div>

              <button type="submit" class="btn btn-taban-primary">ثبت درخواست استرداد</button>
            </form>
          @endif
        </div>
      @endif
    </div>
  </div>
@endsection
