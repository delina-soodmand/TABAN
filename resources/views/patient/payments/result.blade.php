@extends($layout ?? (auth('patient')->check() ? 'patient.layouts.master' : 'patient.layouts.auth'))

@php
  $resultKey = in_array($result ?? 'failure', ['success', 'late', 'pending'], true) ? $result : 'failure';
  $patientLoggedIn = $patientLoggedIn ?? auth('patient')->check();

  $pageTitle = match ($resultKey) {
    'success' => 'نتیجه پرداخت',
    'late' => 'پرداخت پس از پایان مهلت نوبت',
    'pending' => 'پرداخت در حال بررسی',
    default => 'پرداخت ناموفق',
  };

  $heroTitle = match ($resultKey) {
    'success' => 'پرداخت با موفقیت انجام شد',
    'late' => 'پرداخت انجام شد اما نوبت قابل تأیید نیست',
    'pending' => 'وضعیت پرداخت در حال بررسی است',
    default => 'پرداخت ناموفق بود',
  };

  $statusValue = ($appointmentStatus ?? null) instanceof \BackedEnum
    ? $appointmentStatus->value
    : (string) ($appointmentStatus ?? '');
@endphp

@section('title', $pageTitle)
@section('page_title', $heroTitle)
@section('page_subtitle', 'نتیجه تراکنش درگاه پرداخت و وضعیت نوبت شما')

@section('content')
  @if(! $patientLoggedIn)
    <div class="page-head mb-3">
      <div>
        <h1 class="page-title">{{ $heroTitle }}</h1>
        <p class="page-subtitle">نتیجه تراکنش درگاه پرداخت</p>
      </div>
    </div>
  @endif

  @if($resultKey === 'success')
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
      @if($patientLoggedIn)
        <a href="{{ route('patient.appointments.index') }}" class="btn-p btn-p-primary">مشاهده نوبت‌های من</a>
        <a href="{{ route('patient.payments.index') }}" class="btn-p btn-p-soft">پرداخت‌ها و استرداد</a>
      @else
        <a href="{{ route('patient.auth.login') }}" class="btn-p btn-p-primary">بازگشت به ورود / پیگیری نوبت</a>
      @endif
    </div>
  @elseif($resultKey === 'late')
    <div class="callout callout-warn mb-3" role="status">
      <span class="callout-icon" aria-hidden="true">⚠️</span>
      <div>
        <div class="callout-title">{{ $message ?? 'پرداخت شما در درگاه انجام شد، اما این نوبت پیش‌تر لغو شده یا مهلت پرداخت آن به پایان رسیده است؛ لطفاً با پذیرش تابان به شماره 011-33032510 تماس بگیرید.' }}</div>
        @if(!empty($alreadyPaid))
          این تراکنش قبلاً ثبت شده بود؛ هیچ مبلغ اضافه‌ای از حساب شما کسر نشده است.
        @endif
      </div>
    </div>

    <section class="p-card mb-3" aria-labelledby="lateReceiptTitle">
      <div class="p-card-header">
        <h2 class="p-card-title" id="lateReceiptTitle">🧾 رسید پرداخت (نیازمند بررسی پذیرش)</h2>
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
        <span aria-hidden="true">☎️</span>
        <span>این پرداخت در سامانه ثبت شد و توسط پذیرش تابان بررسی می‌شود. برای هماهنگی یا استرداد با شماره <span dir="ltr">011-33032510</span> تماس بگیرید.</span>
      </div>
    </section>

    <div class="btn-row">
      @if($patientLoggedIn)
        <a href="{{ route('patient.payments.index') }}" class="btn-p btn-p-primary">پرداخت‌ها و استرداد</a>
        <a href="{{ route('patient.appointments.index') }}" class="btn-p btn-p-soft">مشاهده نوبت‌های من</a>
      @else
        <a href="{{ route('patient.auth.login') }}" class="btn-p btn-p-primary">بازگشت به ورود / پیگیری نوبت</a>
      @endif
    </div>
  @elseif($resultKey === 'pending')
    <div class="callout callout-warn mb-3" role="status">
      <span class="callout-icon" aria-hidden="true">⏳</span>
      <div>
        <div class="callout-title">{{ $message ?? 'وضعیت پرداخت تراکنش شما در حال بررسی است؛ نیازی به پرداخت مجدد نیست.' }}</div>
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
          <span class="val">{{ $amountLabel ?? '—' }} <span class="small text-muted">(در حال بررسی)</span></span>
        </div>
      </div>
    </section>

    <div class="btn-row">
      @if($patientLoggedIn)
        <a href="{{ route('patient.payments.index') }}" class="btn-p btn-p-primary">پیگیری در بخش پرداخت‌ها</a>
        <a href="{{ route('patient.appointments.index') }}" class="btn-p btn-p-soft">مشاهده نوبت‌های من</a>
      @else
        <a href="{{ route('patient.auth.login') }}" class="btn-p btn-p-primary">بازگشت به ورود / پیگیری نوبت</a>
      @endif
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
      @if($patientLoggedIn)
        <a href="{{ route('patient.appointments.create') }}" class="btn-p btn-p-primary">رزرو مجدد نوبت</a>
        <a href="{{ route('patient.payments.index') }}" class="btn-p btn-p-soft">مشاهده پرداخت‌ها</a>
      @else
        <a href="{{ route('patient.auth.login') }}" class="btn-p btn-p-primary">بازگشت به ورود / پیگیری نوبت</a>
      @endif
    </div>
  @endif
@endsection
