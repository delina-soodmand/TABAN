@extends('patient.layouts.master')

@section('title', 'درگاه آزمایشی پرداخت (شبیه‌ساز)')
@section('page_title', 'درگاه آزمایشی پرداخت — شبیه‌ساز زرین‌پال')
@section('page_subtitle', 'این صفحه فقط در محیط local/testing و وقتی PAYMENT_SANDBOX=true باشد نمایش داده می‌شود و هیچ پولی جابه‌جا نمی‌شود')

@section('content')
  <div class="callout callout-warn mb-3" role="note">
    <span class="callout-icon" aria-hidden="true">🧪</span>
    <div>
      <div class="callout-title">حالت آزمایشی درگاه (Sandbox)</div>
      این یک صفحه شبیه‌سازی‌شده است، نه درگاه واقعی. با انتخاب «پرداخت موفق» یا «پرداخت ناموفق»، دقیقاً همان مسیر
      <span dir="ltr">/panel/payments/callback?Authority=...&amp;Status=OK|NOK</span> اجرا می‌شود تا کل چرخه پرداخت، تأیید نوبت و ثبت در لاگ تست شود.
      در محیط production این مسیرها وجود ندارند.
    </div>
  </div>

  <section class="p-card mb-3" aria-labelledby="sandboxTitle">
    <div class="p-card-header">
      <h2 class="p-card-title" id="sandboxTitle">💳 جزئیات تراکنش آزمایشی</h2>
      <span class="status-pill status-warn">محیط آزمایشی</span>
    </div>

    <div class="summary-table">
      <div class="summary-row">
        <span class="summary-label-sub">پذیرنده</span>
        <span class="val">مرکز تصویربرداری پزشکی تابان (شبیه‌ساز)</span>
      </div>
      <div class="summary-row">
        <span class="summary-label-sub">خدمت</span>
        <span class="val">{{ $serviceName }}</span>
      </div>
      <div class="summary-row">
        <span class="summary-label-sub">کد نوبت</span>
        <span class="val"><span class="code-chip" dir="ltr">{{ $bookingCode }}</span></span>
      </div>
      <div class="summary-row">
        <span class="summary-label-sub">مبلغ قابل پرداخت</span>
        <span class="val">{{ $amountLabel }}</span>
      </div>
      <div class="summary-row">
        <span class="summary-label-sub">شناسه تراکنش (authority)</span>
        <span class="val"><span class="code-chip" dir="ltr">{{ $authority ?? $payment->authority ?? '—' }}</span></span>
      </div>
      <div class="summary-row total">
        <span>مبلغ قابل پرداخت</span>
        <span class="val" style="color: var(--accent);">{{ $amountLabel }}</span>
      </div>
    </div>

    <form method="POST" action="{{ route('patient.payments.sandbox.complete', $payment->id) }}" class="mt-3">
      @csrf
      <div class="btn-row">
        <button type="submit" name="choice" value="success" class="btn-p btn-p-primary">✅ پرداخت موفق (بازگشت با Status=OK)</button>
        <button type="submit" name="choice" value="fail" class="btn-p btn-p-danger">❌ انصراف / پرداخت ناموفق (Status=NOK)</button>
      </div>
    </form>
  </section>
@endsection
