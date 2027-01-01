<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>برگه نوبت {{ $appointment->booking_code }} | {{ $clinicName }}</title>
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
    .print-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; border-bottom: 2px solid var(--ink); padding-bottom: 12px; margin-bottom: 14px; }
    .print-clinic { font-size: 17px; font-weight: 800; line-height: 1.4; }
    .print-clinic-sub { font-size: 11.5px; color: var(--muted); margin-top: 2px; }
    .print-doc-title { font-size: 15px; font-weight: 800; color: var(--accent); white-space: nowrap; }
    .print-code-box { border: 1px dashed var(--line-strong); border-radius: 10px; padding: 6px 10px; text-align: center; margin-top: 6px; }
    .print-code-label { font-size: 10px; color: var(--muted); }
    .print-code { font-size: 15px; font-weight: 800; letter-spacing: .5px; direction: ltr; unicode-bidi: embed; }
    .print-section-title { font-size: 12.5px; font-weight: 800; color: var(--accent); margin: 14px 0 6px; padding-bottom: 3px; border-bottom: 1px solid var(--line); }
    .print-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 18px; }
    .print-grid.cols-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .print-field { min-width: 0; }
    .print-label { font-size: 10.5px; color: var(--muted); margin-bottom: 1px; }
    .print-value { font-size: 12.5px; font-weight: 600; word-break: break-word; }
    .print-value.ltr { direction: ltr; unicode-bidi: embed; text-align: right; }
    .print-table { width: 100%; border-collapse: collapse; font-size: 12px; margin-top: 4px; }
    .print-table th, .print-table td { border: 1px solid var(--line); padding: 5px 8px; text-align: right; }
    .print-table th { background: var(--soft); font-weight: 700; font-size: 11px; color: var(--muted); }
    .print-table td.amount { direction: ltr; unicode-bidi: embed; text-align: left; font-weight: 600; }
    .print-table tr.is-final td { background: var(--accent-soft); font-weight: 800; font-size: 13px; }
    .print-prep { margin: 0; padding: 0 18px 0 0; font-size: 12px; line-height: 1.95; }
    .print-prep li { margin-bottom: 2px; }
    .print-note { font-size: 11.5px; color: var(--secondary); background: var(--soft); border-radius: 10px; padding: 8px 10px; margin-top: 10px; line-height: 1.8; }
    .print-answers { width: 100%; border-collapse: collapse; font-size: 11.5px; margin-top: 4px; }
    .print-answers th, .print-answers td { border: 1px solid var(--line); padding: 4px 8px; text-align: right; vertical-align: top; }
    .print-answers th { width: 42%; background: var(--soft); font-weight: 600; color: var(--secondary); }
    .print-foot { margin-top: 16px; padding-top: 8px; border-top: 1px solid var(--line); display: flex; justify-content: space-between; gap: 12px; font-size: 10.5px; color: var(--muted); }
    .print-footer-note { text-align: center; font-size: 11px; color: var(--secondary); margin-top: 12px; line-height: 1.8; }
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
  $patient = $appointment->patient;
  $service = $appointment->service;
  $branch = $appointment->clinic_branch;
  $device = $appointment->device;
  $doctor = $appointment->doctor_profile;
  $doctorName = $doctor?->staff_user?->name;
  $insuranceCompany = $appointment->patient_insurance?->insurance_company;

  $statusValue = $appointment->status instanceof \BackedEnum ? $appointment->status->value : (string) $appointment->status;
  $statusLabel = $statusLabels[$statusValue] ?? $statusValue;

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

  $formatMoney = function ($amount, ?string $currency = null): string {
    $amount = (float) ($amount ?? 0);
    $currency = strtoupper((string) ($currency ?? 'IRR'));

    if ($currency === 'IRR') {
      return number_format($amount / 10) . ' تومان';
    }

    return number_format($amount) . ' ' . $currency;
  };

  $patientName = trim((string) ($patient->first_name ?? '') . ' ' . (string) ($patient->last_name ?? ''));
  $formAnswers = $appointment->appointment_form_answers
    ? $appointment->appointment_form_answers->sortBy(fn ($answer) => $answer->form_question->sort_order ?? 0)
    : collect();
  $hasDiscount = (float) $appointment->discount_amount > 0;
  $hasInsuranceShare = (float) $appointment->insurance_share_amount > 0;
  $isMri = $service && str_contains(mb_strtolower((string) ($service->name ?? '')), 'mri');
@endphp

  <div class="print-toolbar no-print">
    <a href="{{ route('admin.appointments.show', $appointment) }}" class="btn btn-taban-soft">بازگشت به جزئیات نوبت</a>
    <button type="button" class="btn btn-taban-primary" onclick="window.print()">چاپ برگه نوبت</button>
  </div>

  <main class="print-sheet">
    <div class="print-head">
      <div>
        <div class="print-clinic">{{ $clinicName }}</div>
        <div class="print-clinic-sub">
          @if($branch)
            شعبه {{ $branch->name }}
            @if($branch->address)
              — {{ $branch->address }}
            @endif
          @else
            برگه راهنمای نوبت بیمار
          @endif
        </div>
        @if($branch && $branch->phone)
          <div class="print-clinic-sub">تلفن شعبه: <span dir="ltr">{{ $branch->phone }}</span></div>
        @endif
      </div>

      <div class="text-end">
        <div class="print-doc-title">برگه نوبت بیمار</div>
        <div class="print-code-box">
          <div class="print-code-label">کد نوبت</div>
          <div class="print-code">{{ $appointment->booking_code }}</div>
        </div>
      </div>
    </div>

    <div class="print-section-title">مشخصات بیمار و نوبت</div>
    <div class="print-grid cols-3">
      <div class="print-field">
        <div class="print-label">نام بیمار</div>
        <div class="print-value">{{ $patientName !== '' ? $patientName : '—' }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">موبایل</div>
        <div class="print-value ltr">{{ $patient->phone ?? '—' }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">شماره پرونده</div>
        <div class="print-value ltr">{{ $patient->patient_code ?? '—' }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">خدمت</div>
        <div class="print-value">{{ $service->name ?? '—' }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">تاریخ نوبت (شمسی)</div>
        <div class="print-value">{{ $formatDate($appointment->starts_at, 'l j F Y') }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">ساعت نوبت</div>
        <div class="print-value ltr">{{ \App\Support\JalaliDate::time($appointment->starts_at) }} تا {{ \App\Support\JalaliDate::time($appointment->ends_at) }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">پزشک</div>
        <div class="print-value">
          {{ $doctorName ?: '—' }}
          @if($doctor?->specialty)
            <span class="text-muted" style="font-weight:500;">({{ $doctor->specialty }})</span>
          @endif
        </div>
      </div>
      <div class="print-field">
        <div class="print-label">دستگاه تصویربرداری</div>
        <div class="print-value">{{ $device?->name ?? '—' }}</div>
      </div>
      <div class="print-field">
        <div class="print-label">وضعیت نوبت</div>
        <div class="print-value">{{ $statusLabel }}</div>
      </div>
      @if($appointment->referral_tracking_code)
        <div class="print-field">
          <div class="print-label">کد رهگیری ارجاع</div>
          <div class="print-value ltr">{{ $appointment->referral_tracking_code }}</div>
        </div>
      @endif
      @if($appointment->referring_doctor_name)
        <div class="print-field">
          <div class="print-label">پزشک ارجاع‌کننده</div>
          <div class="print-value">{{ $appointment->referring_doctor_name }}</div>
        </div>
      @endif
      @if($insuranceCompany)
        <div class="print-field">
          <div class="print-label">بیمه</div>
          <div class="print-value">{{ $insuranceCompany->name }}</div>
        </div>
      @endif
    </div>

    <div class="print-section-title">مبالغ نوبت</div>
    <table class="print-table">
      <thead>
        <tr>
          <th>شرح</th>
          <th style="width: 34%;">مبلغ</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>مبلغ خدمت</td>
          <td class="amount">{{ $formatMoney($appointment->service_price_snapshot, $appointment->currency) }}</td>
        </tr>
        @if($hasDiscount)
          <tr>
            <td>تخفیف @if((float) $appointment->discount_percent > 0)({{ number_format((float) $appointment->discount_percent, 2) }}٪)@endif</td>
            <td class="amount">{{ $formatMoney($appointment->discount_amount, $appointment->currency) }}</td>
          </tr>
        @endif
        @if($hasInsuranceShare)
          <tr>
            <td>سهم بیمه</td>
            <td class="amount">{{ $formatMoney($appointment->insurance_share_amount, $appointment->currency) }}</td>
          </tr>
        @endif
        <tr class="is-final">
          <td>مبلغ قابل پرداخت (نهایی)</td>
          <td class="amount">{{ $formatMoney($appointment->final_price_snapshot, $appointment->currency) }}</td>
        </tr>
      </tbody>
    </table>

    @if($branch && ($branch->address || $branch->phone))
      <div class="print-section-title">نشانی و تماس شعبه</div>
      <div class="print-grid">
        <div class="print-field">
          <div class="print-label">نشانی</div>
          <div class="print-value" style="font-weight:500;">{{ $branch->address ?: '—' }}</div>
        </div>
        <div class="print-field">
          <div class="print-label">تلفن</div>
          <div class="print-value ltr">{{ $branch->phone ?: '—' }}</div>
        </div>
      </div>
    @endif

    <div class="print-section-title">آمادگی قبل از مراجعه</div>
    <ul class="print-prep">
      @foreach($prepItems as $item)
        <li>{{ $item }}</li>
      @endforeach
    </ul>

    @if($isMri)
      <div class="print-note">
        اگر باردار هستید یا احتمال بارداری دارید، قبل از ورود به اتاق MRI به پذیرش اطلاع دهید.
      </div>
    @endif

    @if($formAnswers->count() > 0)
      @php
        $filledAnswers = $formAnswers->filter(fn ($answer) => trim((string) ($answer->answer ?? '')) !== '');
      @endphp
      @if($filledAnswers->count() > 0)
        <div class="print-section-title">پاسخ‌های فرم پذیرش</div>
        <table class="print-answers">
          <tbody>
            @foreach($filledAnswers as $answer)
              <tr>
                <th>{{ $answer->form_question->label ?? 'پرسش' }}</th>
                <td>{{ $answer->answer }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    @endif

    @if($appointment->patient_note)
      <div class="print-note">
        <strong>توضیح بیمار:</strong> {{ $appointment->patient_note }}
      </div>
    @endif

    <div class="print-footer-note">
      لطفاً ۱۵ دقیقه زودتر از ساعت نوبت در شعبه حاضر باشید و این برگه یا کد نوبت را همراه داشته باشید.
      @if($branch && $branch->phone)
        <br>برای هماهنگی یا هر پرسش با پذیرش شعبه تماس بگیرید: <span dir="ltr">{{ $branch->phone }}</span>
      @endif
    </div>

    <div class="print-foot">
      <span>کد نوبت: <span dir="ltr">{{ $appointment->booking_code }}</span></span>
      <span>تاریخ چاپ: {{ $formatDate(now(), 'l j F Y') }} — ساعت {{ \App\Support\JalaliDate::time(now()) }}</span>
    </div>
  </main>
</body>
</html>
