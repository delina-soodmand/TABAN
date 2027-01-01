@extends('patient.layouts.master')

@section('title', 'پرداخت‌ها و استرداد')
@section('page_title', 'پرداخت‌ها و استرداد')
@section('page_subtitle', 'تاریخ مالی نوبت‌ها، روش پرداخت و وضعیت قابل استرداد')

@php
  $showDiscount = ($showPrices ?? false) && ! ($depositOnly ?? false);
  $depositOnly = $depositOnly ?? \App\Support\ClinicSettings::isDepositOnly();
  $allowCancellation = $allowCancellation ?? \App\Support\ClinicSettings::allowPatientCancellation();
  $clinicPhone = \App\Support\ClinicSettings::clinicPhonePersian();
  $clinicPhoneTel = \App\Support\ClinicSettings::clinicPhoneTel();
  // ---------------------------------------------------------------------
  // Placeholder data — replace with: $payments, $summary
  // Amounts are stored in IRR (ریال) in the database and displayed in
  // تومان (divide by 10) — see README-PATIENT.md.
  // ---------------------------------------------------------------------
  $summary = $summary ?? [
    'paid_total_label' => '۴٬۴۹۰٬۰۰۰ تومان',
    'discount_total_label' => '۶۶۰٬۰۰۰ تومان',
    'refund_count' => 1,
  ];

  $payments = $payments ?? [
    (object) [
      'id' => 91,
      'date_label' => '۹ دی ۱۴۰۵',
      'service_name' => 'سونوگرافی تیروئید',
      'booking_code' => 'TB-1405-092',
      'method' => 'online',
      'method_label' => 'آنلاین — درگاه زرین‌پال',
      'amount_label' => '۵۶۰٬۰۰۰ تومان',
      'discount_label' => '۱۴۰٬۰۰۰ تومان',
      'discount_source_label' => '۲۰٪ رزرو آنلاین',
      'status' => 'pending',
      'refund' => null,
      'action' => 'continue_payment',
    ],
    (object) [
      'id' => 84,
      'date_label' => '۲۵ آذر ۱۴۰۵',
      'service_name' => 'ام‌آر‌آی زانو راست',
      'booking_code' => 'TB-1405-084',
      'method' => 'online',
      'method_label' => 'آنلاین — درگاه زرین‌پال',
      'amount_label' => '۱٬۹۲۰٬۰۰۰ تومان',
      'discount_label' => '۴۸۰٬۰۰۰ تومان',
      'discount_source_label' => '۲۰٪ رزرو آنلاین',
      'status' => 'paid',
      'refund' => null,
    ],
    (object) [
      'id' => 79,
      'date_label' => '۱۲ آذر ۱۴۰۵',
      'service_name' => 'سی‌تی‌اسکن ریه',
      'booking_code' => 'TB-1405-068',
      'method' => 'pos',
      'method_label' => 'حضوری — کارتخوان (POS)',
      'amount_label' => '۱٬۸۵۰٬۰۰۰ تومان',
      'discount_label' => null,
      'discount_source_label' => null,
      'status' => 'paid',
      'refund' => null,
    ],
    (object) [
      'id' => 66,
      'date_label' => '۲ آذر ۱۴۰۵',
      'service_name' => 'سونوگرافی شکم و لگن',
      'booking_code' => 'TB-1405-051',
      'method' => 'online',
      'method_label' => 'آنلاین — درگاه زرین‌پال',
      'amount_label' => '۷۲۰٬۰۰۰ تومان',
      'discount_label' => '۱۸۰٬۰۰۰ تومان',
      'discount_source_label' => '۲۰٪ رزرو آنلاین',
      'status' => 'refunded',
      'refund' => (object) [
        'amount_label' => '۷۲۰٬۰۰۰ تومان',
        'status' => 'processed',
        'reason' => 'لغو نوبت بیش از ۲۴ ساعت قبل از نوبت',
        'processed_at_label' => '۳ آذر ۱۴۰۵',
      ],
    ],
    (object) [
      'id' => 58,
      'date_label' => '۲۰ آبان ۱۴۰۵',
      'service_name' => 'سی‌تی‌اسکن سینوس‌ها',
      'booking_code' => 'TB-1405-039',
      'method' => 'online',
      'method_label' => 'آنلاین — درگاه زرین‌پال',
      'amount_label' => '۱٬۴۸۰٬۰۰۰ تومان',
      'discount_label' => '۳۷۰٬۰۰۰ تومان',
      'discount_source_label' => '۲۰٪ رزرو آنلاین',
      'status' => 'failed',
      'refund' => null,
    ],
  ];
@endphp

@section('content')
  {{-- Summary stats --}}
  <div class="mini-stats">
    <div class="mini-stat">
      <div class="mini-stat-label">مجموع پرداخت‌های موفق</div>
      <div class="mini-stat-value">{{ $summary['paid_total_label'] ?? '—' }}</div>
    </div>
    @if($showDiscount)
      <div class="mini-stat">
        <div class="mini-stat-label">صرفه‌جویی با تخفیف آنلاین</div>
        <div class="mini-stat-value accent">{{ $summary['discount_total_label'] ?? '—' }}</div>
      </div>
    @endif
    <div class="mini-stat">
      <div class="mini-stat-label">استردادهای ثبت‌شده</div>
      <div class="mini-stat-value">{{ $summary['refund_count'] ?? 0 }} مورد</div>
    </div>
  </div>

  @if($depositOnly)
    <div class="callout callout-info mb-3" role="note">
      <span class="callout-icon" aria-hidden="true">💳</span>
      <div>
        <div class="callout-title">مبالغ پرداخت آنلاین «بیعانهٔ رزرو نوبت» است</div>
        مبلغ بیعانه هنگام قطعی‌کردن نوبت آنلاین دریافت می‌شود؛ هزینهٔ نهایی خدمت بسته به بیمه و نوع خدمت در پذیرش کلینیک محاسبه می‌شود.
      </div>
    </div>
  @endif

  <div class="callout callout-info mb-3" role="note">
    <span class="callout-icon" aria-hidden="true">↩️</span>
    <div>
      @if($allowCancellation)
        <div class="callout-title">استرداد چگونه انجام می‌شود؟</div>
        اگر نوبت پرداخت‌شده را تا ۲۴ ساعت قبل لغو کنید، مبلغ به‌صورت کامل و طبق قوانین لغو به حساب شما بازمی‌گردد. استرداد درگاه آنلاین معمولاً
        بین ۳ تا ۷ روز کاری در حساب شما می‌نشیند و وضعیت آن در ستون «استرداد» همین جدول نمایش داده می‌شود.
      @else
        <div class="callout-title">لغو نوبت و استرداد وجه به‌صورت آنلاین فعال نیست</div>
        برای لغو نوبت، هماهنگی استرداد یا سؤال دربارهٔ بیعانه با پذیرش کلینیک تماس بگیرید:
        <a href="tel:{{ $clinicPhoneTel }}" dir="ltr">{{ $clinicPhone }}</a>
        — وضعیت استردادهای ثبت‌شده توسط پذیرش در ستون «استرداد» همین جدول نمایش داده می‌شود.
      @endif
    </div>
  </div>

  {{-- Filter chips --}}
  <div class="filter-chips" data-filter-group="payments" role="group" aria-label="فیلتر پرداخت‌ها">
    <button type="button" class="filter-chip is-active" data-filter-chip="payments" data-filter-value="all" aria-pressed="true">همه</button>
    <button type="button" class="filter-chip" data-filter-chip="payments" data-filter-value="online" aria-pressed="false">پرداخت آنلاین</button>
    <button type="button" class="filter-chip" data-filter-chip="payments" data-filter-value="pos" aria-pressed="false">پرداخت حضوری</button>
  </div>

  <div class="p-table-wrap" data-filter-container="payments">
    <table class="p-table">
      <caption class="sr-only">تاریخ پرداخت‌ها، تخفیف و استردادها</caption>
      <thead>
        <tr>
          <th scope="col">تاریخ</th>
          <th scope="col">خدمت / کد نوبت</th>
          <th scope="col">روش پرداخت</th>
          <th scope="col">مبلغ</th>
          @if($showDiscount)
            <th scope="col">تخفیف اعمال‌شده</th>
          @endif
          <th scope="col">وضعیت پرداخت</th>
          <th scope="col">استرداد</th>
        </tr>
      </thead>
      <tbody>
        @forelse($payments as $payment)
          @php
            $paymentStatus = $payment->status instanceof \BackedEnum ? $payment->status->value : (string) $payment->status;
            $filterMethod = $payment->method === 'online' ? 'online' : 'pos';
          @endphp
          <tr data-filter-item="{{ $filterMethod }}">
            <td>
              <span class="cell-main">{{ $payment->date_label }}</span>
            </td>
            <td>
              <span class="cell-main">{{ $payment->service_name }}</span>
              <span class="cell-sub" dir="ltr">{{ $payment->booking_code }}</span>
            </td>
            <td>
              <span class="cell-main" style="font-weight: 600;">{{ $payment->method_label }}</span>
            </td>
            <td>
              <span class="amount">{{ $payment->amount_label }}</span>
            </td>
            @if($showDiscount)
              <td>
                @if(!empty($payment->discount_label))
                  <span class="amount-discount">{{ $payment->discount_label }}</span>
                  <span class="cell-sub">{{ $payment->discount_source_label }}</span>
                @else
                  <span class="amount-muted">—</span>
                @endif
              </td>
            @endif
            <td>
              <x-patient.status-badge :status="$payment->status" type="payment" />
              @if($paymentStatus === 'pending' && ($payment->action ?? '') === 'continue_payment')
                <div class="mt-2">
                  @if(Route::has('patient.payments.pay'))
                    <form method="POST" action="{{ route('patient.payments.pay', $payment->id) }}" class="d-inline">
                      @csrf
                      @if(!empty($payment->idempotency_key))
                        <input type="hidden" name="idempotency_key" value="{{ $payment->idempotency_key }}">
                      @endif
                      <button type="submit" class="btn-p btn-p-sm btn-p-accent">💳 ادامه پرداخت</button>
                    </form>
                  @endif
                </div>
              @elseif($paymentStatus === 'failed')
                <span class="cell-sub">مبلغی از حساب شما کسر نشده است.</span>
              @endif
            </td>
            <td>
              @if(!empty($payment->refund))
                <div class="refund-cell">
                  <x-patient.status-badge :status="$payment->refund->status" type="refund" />
                  <span class="refund-amount">مبلغ: {{ $payment->refund->amount_label }}</span>
                  <span class="cell-sub">{{ $payment->refund->reason ?? '' }}</span>
                  @if(!empty($payment->refund->processed_at_label))
                    <span class="cell-sub">تاریخ انجام: {{ $payment->refund->processed_at_label }}</span>
                  @endif
                </div>
              @else
                <span class="amount-muted">—</span>
              @endif
            </td>
          </tr>
        @empty
          <tr>
            <td colspan="{{ $showDiscount ? 7 : 6 }}" class="text-center text-muted" style="padding: 28px 12px;">
              هنوز پرداختی ثبت نشده است.
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  <div class="small text-muted mt-2 d-md-none">
    برای مشاهده ستون‌ها، جدول را به چپ و راست بکشید.
  </div>

  @if($showDiscount)
    <div class="callout callout-success mt-3" role="note">
      <span class="callout-icon" aria-hidden="true">🏷️</span>
      <div>
        <div class="callout-title">تخفیف ۲۰٪ رزرو آنلاین در فاکتور شما ثبت شده است</div>
        مبلغ تخفیف روی هر نوبت به‌صورت جداگانه در ستون «تخفیف اعمال‌شده» نگه داشته می‌شود تا اگر بعداً تعرفه‌ها تغییر کند، سابقه مالی شما دست‌نخورده بماند.
        قیمت‌های نمایش‌داده‌شده به تومان است.
      </div>
    </div>
  @else
    <div class="callout callout-success mt-3" role="note">
      <span class="callout-icon" aria-hidden="true">🧾</span>
      <div>
        مبالغ نمایش‌داده‌شده به تومان و مربوط به پرداخت‌های ثبت‌شده (بیعانهٔ رزرو نوبت یا پرداخت حضوری) است. هزینهٔ نهایی خدمت در پذیرش کلینیک محاسبه می‌شود.
      </div>
    </div>
  @endif
@endsection
