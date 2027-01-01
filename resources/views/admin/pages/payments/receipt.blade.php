<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>رسید پرداخت {{ $receiptNumber }} | {{ $clinicName }}</title>
  <link rel="stylesheet" href="{{ asset('frontend/assets/bootstrap/bootstrap.rtl.min.css') }}">
  <link rel="stylesheet" href="{{ asset('admin/css/admin.css') }}">
  <style>
    @page { size: A4 portrait; margin: 12mm; }
    html, body { background: var(--soft); }
    .print-toolbar {
      max-width: 190mm; margin: 16px auto 0; display: flex; flex-wrap: wrap;
      gap: 8px; align-items: center; justify-content: space-between;
    }
    .print-sheet {
      background: #ffffff; border: 1px solid var(--line); border-radius: 16px;
      max-width: 190mm; margin: 14px auto 24px; padding: 22px 24px; color: var(--ink);
    }
    .receipt-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; border-bottom: 2px solid var(--ink); padding-bottom: 12px; margin-bottom: 14px; }
    .receipt-clinic { font-size: 17px; font-weight: 800; line-height: 1.4; }
    .receipt-clinic-sub { font-size: 11.5px; color: var(--muted); margin-top: 2px; }
    .receipt-title { font-size: 15px; font-weight: 800; color: var(--accent); white-space: nowrap; }
    .receipt-code-box { border: 1px dashed var(--line-strong); border-radius: 10px; padding: 6px 10px; text-align: center; margin-top: 6px; }
    .receipt-code-label { font-size: 10px; color: var(--muted); }
    .receipt-code { font-size: 15px; font-weight: 800; letter-spacing: .5px; direction: ltr; unicode-bidi: embed; }
    .receipt-section-title { font-size: 12.5px; font-weight: 800; color: var(--accent); margin: 14px 0 6px; padding-bottom: 3px; border-bottom: 1px solid var(--line); }
    .receipt-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px 18px; }
    .receipt-grid.cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .receipt-field { min-width: 0; }
    .receipt-label { font-size: 10.5px; color: var(--muted); margin-bottom: 1px; }
    .receipt-value { font-size: 12.5px; font-weight: 600; word-break: break-word; }
    .receipt-value.ltr { direction: ltr; unicode-bidi: embed; text-align: right; }
    .receipt-amount-box {
      margin-top: 12px; border: 1.5px solid var(--accent); background: var(--accent-soft);
      border-radius: 12px; padding: 10px 14px; display: flex; flex-wrap: wrap;
      align-items: center; justify-content: space-between; gap: 8px;
    }
    .receipt-amount-label { font-size: 11.5px; color: var(--accent); font-weight: 700; }
    .receipt-amount { font-size: 20px; font-weight: 800; color: var(--accent); direction: ltr; unicode-bidi: embed; }
    .receipt-table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 4px; }
    .receipt-table th, .receipt-table td { border: 1px solid var(--line); padding: 5px 8px; text-align: right; }
    .receipt-table th { background: var(--soft); font-weight: 700; font-size: 11px; color: var(--muted); width: 30%; }
    .receipt-table td.amount { direction: ltr; unicode-bidi: embed; text-align: left; font-weight: 600; }
    .receipt-note { font-size: 11.5px; color: var(--secondary); background: var(--soft); border-radius: 10px; padding: 8px 10px; margin-top: 12px; line-height: 1.8; }
    .receipt-sign { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; margin-top: 26px; }
    .receipt-sign-box { border-top: 1px dashed var(--line-strong); padding-top: 6px; font-size: 11px; color: var(--muted); text-align: center; }
    .receipt-foot { margin-top: 16px; padding-top: 8px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 12px; font-size: 10.5px; color: var(--muted); }
    @media print {
      html, body { background: #ffffff !important; }
      .no-print { display: none !important; }
      .print-sheet {
        border: 0 !important; border-radius: 0 !important; box-shadow: none !important;
        margin: 0 !important; max-width: none !important; width: 100% !important; padding: 0 !important;
      }
      .print-sheet a { color: inherit !important; text-decoration: none !important; }
      * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
</head>
<body class="taban-admin print-page">
@php
  $branch = $appointment?->clinic_branch;
  $service = $appointment?->service;
  $methodLabel = $methodLabels[$payment->payment_method] ?? (string) $payment->payment_method;
  $typeLabel = $typeLabels[$payment->type] ?? (string) $payment->type;
  $statusLabel = $statusLabels[$paymentStatusValue] ?? $paymentStatusValue;

  $paidAt = $payment->paid_at ?? $payment->created_at;

  $formatDate = function ($value, string $format = 'Y/m/d H:i') {
    if (! $value) {
      return '—';
    }

    try {
      return \App\Support\JalaliDate::label($value, $format);
    } catch (\Throwable) {
      return $value instanceof \Carbon\Carbon ? $value->format('Y-m-d') : (string) $value;
    }
  };

  $refId = $payment->ref_id ?: ($payment->gateway_transaction_id ?: $payment->authority);
  $patientName = trim((string) ($patient->first_name ?? '') . ' ' . (string) ($patient->last_name ?? ''));
  $recorderName = $payment->recorded_by_staff_user?->name;
  $isRial = strtoupper((string) ($payment->currency ?? 'IRR')) === 'IRR';
  $hasRefunds = ($processedToman > 0) || ($pendingToman > 0);
@endphp

  <div class="print-toolbar no-print">
    <a href="{{ route('admin.payments.show', $payment) }}" class="btn btn-taban-soft">بازگشت به جزئیات پرداخت</a>
    <button type="button" class="btn btn-taban-primary" onclick="window.print()">چاپ رسید پرداخت</button>
  </div>

  <main class="print-sheet">
    <div class="receipt-head">
      <div>
        <div class="receipt-clinic">{{ $clinicName }}</div>
        <div class="receipt-clinic-sub">
          @if($branch)
            شعبه {{ $branch->name }}
            @if($branch->address)
              — {{ $branch->address }}
            @endif
          @else
            رسید پرداخت بیمار
          @endif
        </div>
        @if($branch && $branch->phone)
          <div class="receipt-clinic-sub">تلفن شعبه: <span dir="ltr">{{ $branch->phone }}</span></div>
        @endif
      </div>

      <div class="text-end">
        <div class="receipt-title">رسید پرداخت</div>
        <div class="receipt-code-box">
          <div class="receipt-code-label">شماره رسید</div>
          <div class="receipt-code">{{ $receiptNumber }}</div>
        </div>
      </div>
    </div>

    <div class="receipt-amount-box">
      <span class="receipt-amount-label">مبلغ پرداخت‌شده (تومان)</span>
      <span class="receipt-amount">{{ number_format($paidToman) }} تومان</span>
    </div>
    @if($isRial)
      <div class="receipt-clinic-sub" style="margin-top:4px;">معادل {{ number_format((float) $payment->amount) }} ریال</div>
    @endif

    <div class="receipt-section-title">مشخصات پرداخت</div>
    <div class="receipt-grid">
      <div class="receipt-field">
        <div class="receipt-label">شناسه پرداخت</div>
        <div class="receipt-value ltr">#{{ $payment->id }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">تاریخ پرداخت (شمسی)</div>
        <div class="receipt-value">{{ $formatDate($paidAt, 'l j F Y') }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">ساعت پرداخت</div>
        <div class="receipt-value ltr">{{ \App\Support\JalaliDate::time($paidAt) }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">روش پرداخت</div>
        <div class="receipt-value">{{ $methodLabel }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">نوع پرداخت</div>
        <div class="receipt-value">{{ $typeLabel }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">وضعیت پرداخت</div>
        <div class="receipt-value">{{ $statusLabel }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">شماره پیگیری / مرجع</div>
        <div class="receipt-value ltr">{{ $refId ?: '—' }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">ثبت‌کننده (پرسنل)</div>
        <div class="receipt-value">{{ $recorderName ?: '—' }}</div>
      </div>
      <div class="receipt-field">
        <div class="receipt-label">تاریخ ثبت در سامانه</div>
        <div class="receipt-value">{{ $formatDate($payment->created_at, 'Y/m/d H:i') }}</div>
      </div>
      @if($payment->gateway)
        <div class="receipt-field">
          <div class="receipt-label">درگاه</div>
          <div class="receipt-value ltr">{{ $payment->gateway }}</div>
        </div>
      @endif
      @if($payment->gateway_transaction_id)
        <div class="receipt-field">
          <div class="receipt-label">شناسه تراکنش درگاه</div>
          <div class="receipt-value ltr">{{ $payment->gateway_transaction_id }}</div>
        </div>
      @endif
      @if($payment->authority)
        <div class="receipt-field">
          <div class="receipt-label">Authority</div>
          <div class="receipt-value ltr">{{ $payment->authority }}</div>
        </div>
      @endif
    </div>

    <div class="receipt-section-title">بیمار، نوبت و خدمت</div>
    <table class="receipt-table">
      <tbody>
        <tr>
          <th>نام بیمار</th>
          <td>{{ $patientName !== '' ? $patientName : '—' }}</td>
        </tr>
        <tr>
          <th>موبایل / کد ملی</th>
          <td>
            <span dir="ltr">{{ $patient->phone ?? '—' }}</span>
            @if(! empty($patient->national_code))
              — <span dir="ltr">{{ $patient->national_code }}</span>
            @endif
          </td>
        </tr>
        <tr>
          <th>کد نوبت</th>
          <td dir="ltr" style="text-align:right;">{{ $appointment->booking_code ?? '—' }}</td>
        </tr>
        <tr>
          <th>خدمت</th>
          <td>{{ $service->name ?? '—' }}</td>
        </tr>
        <tr>
          <th>زمان نوبت</th>
          <td>
            @if($appointment && $appointment->starts_at)
              {{ $formatDate($appointment->starts_at, 'l j F Y') }} — ساعت
              <span dir="ltr">{{ \App\Support\JalaliDate::time($appointment->starts_at) }}</span>
            @else
              —
            @endif
          </td>
        </tr>
        @if($branch)
          <tr>
            <th>شعبه</th>
            <td>{{ $branch->name }}</td>
          </tr>
        @endif
      </tbody>
    </table>

    @if($hasRefunds)
      <div class="receipt-section-title">وضعیت استرداد</div>
      <table class="receipt-table">
        <tbody>
          <tr>
            <th>استرداد انجام‌شده</th>
            <td class="amount">{{ number_format($processedToman) }} تومان</td>
          </tr>
          <tr>
            <th>استرداد در انتظار</th>
            <td class="amount">{{ number_format($pendingToman) }} تومان</td>
          </tr>
        </tbody>
      </table>
    @endif

    <div class="receipt-note">
      این رسید فقط برای پرداخت‌های ثبت‌شده در سامانه تابان صادر شده است. برای پیگیری وضعیت نوبت یا نتیجه تصویربرداری، کد نوبت
      <span dir="ltr">{{ $appointment->booking_code ?? '' }}</span>
      را به پذیرش شعبه اعلام کنید.
    </div>

    <div class="receipt-sign">
      <div class="receipt-sign-box">امضای پرداخت‌کننده</div>
      <div class="receipt-sign-box">مهر و امضای پذیرش کلینیک</div>
    </div>

    <div class="receipt-foot">
      <span>شماره رسید: <span dir="ltr">{{ $receiptNumber }}</span></span>
      <span>تاریخ چاپ: {{ $formatDate(now(), 'l j F Y') }} — ساعت {{ \App\Support\JalaliDate::time(now()) }}</span>
    </div>
  </main>
</body>
</html>
