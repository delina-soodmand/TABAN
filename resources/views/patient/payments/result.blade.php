@extends('patient.layouts.master')

@section('title', $result === 'success' ? 'نتیجه پرداخت' : 'پرداخت ناموفق')
@section('page_title', $result === 'success' ? 'پرداخت با موفقیت انجام شد' : 'پرداخت ناموفق بود')
@section('page_subtitle', 'نتیجه تراکنش درگاه پرداخت و وضعیت نوبت شما')

@section('content')
  @php
    $isSuccess = ($result ?? 'failure') === 'success';
    $statusValue = ($appointmentStatus ?? null) instanceof \BackedEnum
      ? $appointmentStatus->value
      : (string) ($appointmentStatus ?? '');
  @endphp

  @if($isSuccess)
    <div class="callout callout-success mb-3" role="status">
      <span class="callout-icon" aria-hidden="true">✅</span>
      <div>
        <div class="callout-title">{{ $message ?? 'پرداخت با موفقیت انجام شد و نوبت شما تأیید گردید.' }}</div>
        @if(!empty($alreadyPaid))
          این تراکنش قبلاً ثبت و تأیید شده بود؛ هیچ مبلغ اضافه‌ای از حساب شما کسر نشده است.
        @endif
      </div>
    </div>

    <section class="p-card mb-3" aria-labelledby="receiptTitle">
      <div class="p-card-header">
        <h2 class="p-card-title" id="receiptTitle">🧾 رسید پرداخت</h2>
        @if($statusValue !== '')
          <x-patient.status-badge :status="$appointmentStatus" type="appointment" />
        @endif
      </div>

      <div class="summary-table">
        <div class="summary-row">
          <span class="summary-label-sub">خدمت</span>
          <span class="val">{{ $serviceName ?? 'خدمت تصویربرداری' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">کد نوبت</span>
          <span class="val"><span class="code-chip" dir="ltr">{{ $bookingCode ?? '—' }}</span></span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">زمان نوبت</span>
          <span class="val">{{ $startsAtLabel ?? '—' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">شعبه</span>
          <span class="val">{{ $branchName ?? 'شعبه تابان' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">مبلغ پرداخت‌شده</span>
          <span class="val">{{ $amountLabel ?? '—' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">کد پیگیری درگاه (ref_id)</span>
          <span class="val"><span class="code-chip" dir="ltr">{{ $refId ?? '—' }}</span></span>
        </div>
        @if(!empty($paidAtLabel))
          <div class="summary-row">
            <span class="summary-label-sub">تاریخ پرداخت</span>
            <span class="val">{{ $paidAtLabel }}</span>
          </div>
        @endif
      </div>

      <div class="signed-note mt-3">
        <span aria-hidden="true">🔐</span>
        <span>این رسید در تاریخچه «پرداخت‌ها» نیز قابل مشاهده است. در صورت لغو نوبت طبق قانون لغو، مبلغ قابل استرداد در همان بخش پیگیری می‌شود.</span>
      </div>
    </section>

    <div class="btn-row">
      <a href="{{ route('patient.appointments.index') }}" class="btn-p btn-p-primary">مشاهده نوبت‌های من</a>
      <a href="{{ route('patient.payments.index') }}" class="btn-p btn-p-soft">پرداخت‌ها و استرداد</a>
    </div>
  @else
    <div class="callout callout-warn mb-3" role="alert">
      <span class="callout-icon" aria-hidden="true">⚠️</span>
      <div>
        <div class="callout-title">{{ $message ?? 'پرداخت ناموفق بود یا لغو شد. مبلغی از حساب شما کسر نشده است.' }}</div>
        زمان نگه‌داشته‌شده این نوبت آزاد شد تا بتوانید زمان دیگری را رزرو کنید.
      </div>
    </div>

    <section class="p-card mb-3">
      <div class="summary-table">
        <div class="summary-row">
          <span class="summary-label-sub">خدمت</span>
          <span class="val">{{ $serviceName ?? 'خدمت تصویربرداری' }}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">کد نوبت</span>
          <span class="val"><span class="code-chip" dir="ltr">{{ $bookingCode ?? '—' }}</span></span>
        </div>
        <div class="summary-row">
          <span class="summary-label-sub">مبلغ</span>
          <span class="val">{{ $amountLabel ?? '—' }} <span class="small text-muted">(کسر نشده)</span></span>
        </div>
      </div>
    </section>

    <div class="btn-row">
      <a href="{{ route('patient.appointments.create') }}" class="btn-p btn-p-primary">رزرو مجدد نوبت</a>
      <a href="{{ route('patient.payments.index') }}" class="btn-p btn-p-soft">مشاهده پرداخت‌ها</a>
    </div>
  @endif
@endsection
