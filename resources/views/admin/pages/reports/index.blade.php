@extends('admin.layouts.master')

@section('title', 'گزارش‌های مالی و عملیاتی')
@section('page_title', 'گزارش‌های مالی و عملیاتی')
@section('page_subtitle', 'درآمد خالص، روند روزانه، مقایسهٔ شعبه‌ها، پرکارترین خدمات و سهم بیمه در برابر سهم بیمار — همه بر پایهٔ دادهٔ واقعی دیتابیس')

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
  <style>
    .report-progress {
      height: 10px;
      border-radius: 999px;
      background: var(--soft);
      border: 1px solid var(--line);
      overflow: hidden;
    }
    .report-progress > span {
      display: block;
      height: 100%;
      border-radius: 999px;
      background: var(--accent);
    }
    .report-progress > span.is-accent { background: var(--accent); }
    .report-progress > span.is-info { background: var(--info-fg); }
    .report-progress > span.is-neutral { background: var(--muted); }
    .report-progress > span.is-ok { background: var(--ok-fg); }
    .report-progress > span.is-warn { background: var(--warn-fg); }
    .report-progress > span.is-danger { background: var(--danger-fg); }
    .report-chart-wrap { width: 100%; overflow-x: auto; }
    .report-chart { width: 100%; height: auto; display: block; min-width: 520px; }
    .report-legend { display: flex; flex-wrap: wrap; gap: 8px 18px; font-size: 12px; color: var(--secondary); }
    .report-legend-dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-inline-end: 5px; vertical-align: -1px; }
    .report-range-note { font-size: 12.5px; color: var(--muted); }
  </style>
@endpush

@section('page_actions')
  @if(Route::has('admin.exports.payments'))
    <a href="{{ route('admin.exports.payments', $exportQuery) }}" class="btn btn-taban-soft">خروجی اکسل پرداخت‌ها (CSV)</a>
  @endif
  @if(Route::has('admin.exports.appointments'))
    <a href="{{ route('admin.exports.appointments', $exportQuery) }}" class="btn btn-taban-soft">خروجی اکسل نوبت‌ها (CSV)</a>
  @endif
@endsection

@section('content')
  @php
    $pd = fn ($value) => \App\Support\PersianDigits::toPersian((string) $value);

    $toman = function ($value) use ($pd) {
      return $pd(number_format((float) $value, 0, '.', '٬'));
    };

    $pctLabel = function ($value) use ($pd) {
      $rounded = round((float) $value, 1);
      $text = abs($rounded - round($rounded)) < 0.05
        ? number_format($rounded, 0)
        : number_format($rounded, 1, '٫');

      return $pd($text) . '٪';
    };

    $rangeStartLabel = $pd(\App\Support\JalaliDate::toJalaliString($dateFrom, 'Y/m/d'));
    $rangeEndLabel = $pd(\App\Support\JalaliDate::toJalaliString($dateTo, 'Y/m/d'));

    $trendPoints = $trend['points'] ?? [];
    $trendCount = count($trendPoints);
    $trendMax = (float) ($trend['max'] ?? 0);
    $trendTotal = (float) ($trend['total'] ?? 0);

    // ---- Inline SVG chart geometry (RTL: earliest bucket on the right) ----
    $chartW = 760;
    $chartH = 250;
    $padTop = 16;
    $padBottom = 38;
    $padLeft = 8;
    $padRight = 78;
    $plotW = $chartW - $padLeft - $padRight;
    $plotH = $chartH - $padTop - $padBottom;
    $baselineY = $padTop + $plotH;
    $scaleMax = $trendMax > 0 ? $trendMax : 1;
    $step = $trendCount > 0 ? $plotW / $trendCount : $plotW;
    $barW = $trendCount > 0 ? max(2.0, min(36.0, $step * 0.62)) : 0.0;
    $labelEvery = $trendCount > 0 ? max(1, (int) ceil($trendCount / 8)) : 1;

    $compactToman = function ($value) use ($pd) {
      $value = (float) $value;

      if ($value >= 1000000000) {
        return $pd(number_format($value / 1000000000, 1, '٫')) . ' میلیارد';
      }

      if ($value >= 1000000) {
        return $pd(number_format($value / 1000000, 1, '٫')) . ' میلیون';
      }

      if ($value >= 1000) {
        return $pd(number_format($value / 1000, 0, '.', '٬')) . ' هزار';
      }

      return $pd(number_format($value, 0, '.', '٬'));
    };

    $peak = $trend['peak'] ?? null;
    $peakPositive = $peak !== null && (float) $peak['revenue'] > 0;
  @endphp

  {{-- Quick range pills --}}
  <div class="filter-pills mb-3">
    @foreach($quickRanges as $range)
      <a href="{{ route('admin.reports.index', array_filter(['date_from_jalali' => $range['from_jalali'], 'date_to_jalali' => $range['to_jalali'], 'clinic_branch_id' => $branchId])) }}"
         class="filter-pill {{ $range['active'] ? 'active' : '' }}">{{ $range['label'] }}</a>
    @endforeach
    <a href="{{ route('admin.reports.index') }}" class="filter-pill">بازنشانی فیلترها</a>
  </div>

  {{-- Filter bar --}}
  <form method="GET" action="{{ route('admin.reports.index') }}" class="surface-card mb-3" autocomplete="off">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label for="report-branch" class="form-label small text-muted mb-1">شعبه</label>
        <select id="report-branch" name="clinic_branch_id" class="form-select">
          <option value="">همه شعبه‌ها</option>
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}" @selected($branchId !== null && (int) $branchId === (int) $branch->id)>{{ $branch->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label for="report-from-jalali" class="form-label small text-muted mb-1">از تاریخ — شمسی</label>
        <input type="text"
               id="report-from-jalali"
               name="date_from_jalali"
               value="{{ $dateFromJalali }}"
               class="form-control jalali-picker-input"
               data-jalali-picker
               data-target="#report-from"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="report-from" name="date_from" value="{{ $dateFrom->toDateString() }}">
      </div>
      <div class="col-6 col-md-3">
        <label for="report-to-jalali" class="form-label small text-muted mb-1">تا تاریخ — شمسی</label>
        <input type="text"
               id="report-to-jalali"
               name="date_to_jalali"
               value="{{ $dateToJalali }}"
               class="form-control jalali-picker-input"
               data-jalali-picker
               data-target="#report-to"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="report-to" name="date_to" value="{{ $dateTo->toDateString() }}">
      </div>
      <div class="col-12 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary flex-grow-1">اعمال بازه</button>
        <a href="{{ route('admin.reports.index') }}" class="btn btn-taban-soft">بازنشانی</a>
      </div>
    </div>
    <div class="report-range-note mt-2">
      بازهٔ گزارش: از <strong>{{ $rangeStartLabel }}</strong> تا <strong>{{ $rangeEndLabel }}</strong>
      ({{ $pd($rangeDays) }} روز) · مبالغ به تومان (ریال ÷ ۱۰) · سرور هم تاریخ شمسی و هم میلادی را می‌پذیرد.
    </div>
  </form>

  {{-- KPI Row 1 --}}
  <div class="row g-3 mb-3">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="درآمد خالص (تومان)"
        :value="$toman($kpis['net_revenue_toman'])"
        :meta="'دریافتی ' . $toman($kpis['gross_payments_toman']) . ' − استرداد ' . $toman($kpis['refunds_toman'])"
        accent
      />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="کل نوبت‌های بازه"
        :value="$pd(number_format($kpis['appointments_total'], 0, '.', '٬'))"
        :meta="$pd(number_format($kpis['appointments_completed'], 0, '.', '٬')) . ' تکمیل‌شده · ' . $pd(number_format($kpis['appointments_cancelled'], 0, '.', '٬')) . ' لغوشده · ' . $pd(number_format($kpis['appointments_no_show'], 0, '.', '٬')) . ' عدم مراجعه'"
      />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="سهم رزرو آنلاین"
        :value="$pctLabel($kpis['online_share'])"
        :meta="$pd(number_format($kpis['online_count'], 0, '.', '٬')) . ' آنلاین · ' . $pd(number_format($kpis['walkin_count'], 0, '.', '٬')) . ' حضوری/تلفنی'"
      />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card
        label="مجموع تخفیف داده‌شده (تومان)"
        :value="$toman($kpis['discount_toman'])"
        meta="روی نوبت‌های لغونشدهٔ همین بازه"
      />
    </div>
  </div>

  {{-- KPI Row 2 --}}
  <div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
      <x-admin.kpi-card
        label="استردادهای پردازش‌شده (تومان)"
        :value="$toman($kpis['refunds_toman'])"
        :meta="$pd(number_format($kpis['refunds_count'], 0, '.', '٬')) . ' فقره استرداد انجام‌شده'"
      />
    </div>
    <div class="col-12 col-md-4">
      <x-admin.kpi-card
        label="نرخ لغو نوبت"
        :value="$pctLabel($kpis['cancel_rate'])"
        :meta="$pd(number_format($kpis['appointments_cancelled'], 0, '.', '٬')) . ' نوبت لغو شده'"
      />
    </div>
    <div class="col-12 col-md-4">
      <x-admin.kpi-card
        label="نرخ عدم مراجعه (No-Show)"
        :value="$pctLabel($kpis['no_show_rate'])"
        :meta="$pd(number_format($kpis['appointments_no_show'], 0, '.', '٬')) . ' نوبت بدون مراجعه'"
      />
    </div>
  </div>

  <div class="row g-3 mb-3">
    {{-- Revenue trend chart --}}
    <div class="col-12 col-xl-8">
      <div class="surface-card h-100">
        <div class="surface-card-header">
          <div>
            <h2 class="surface-card-title">روند درآمد خالص (تومان)</h2>
            <div class="small text-muted mt-1">
              @if((int) ($trend['bucket_days'] ?? 1) > 1)
                هر ستون = {{ $pd((int) $trend['bucket_days']) }} روز (از راست: قدیمی‌تر → چپ: جدیدتر)
              @else
                هر ستون = یک روز (از راست: قدیمی‌تر → چپ: جدیدتر)
              @endif
            </div>
          </div>
          <span class="status-pill status-neutral">بدون کتابخانهٔ خارجی · SVG داخلی</span>
        </div>

        <div class="report-chart-wrap">
          <svg class="report-chart"
               viewBox="0 0 {{ $chartW }} {{ $chartH }}"
               role="img"
               aria-label="نمودار ستونی درآمد خالص در بازهٔ انتخاب‌شده"
               preserveAspectRatio="xMidYMid meet">
            {{-- horizontal grid lines + y labels on the right (RTL) --}}
            @for($g = 0; $g <= 4; $g++)
              @php
                $level = $g / 4;
                $gridY = $baselineY - ($plotH * $level);
                $gridValue = $scaleMax * $level;
              @endphp
              <line x1="{{ $padLeft }}" y1="{{ round($gridY, 2) }}" x2="{{ $padLeft + $plotW }}" y2="{{ round($gridY, 2) }}"
                    stroke="{{ $g === 0 ? 'var(--line-strong)' : 'var(--line)' }}"
                    stroke-width="{{ $g === 0 ? 1.2 : 1 }}"
                    @if($g > 0) stroke-dasharray="3 4" @endif />
              <text x="{{ $padLeft + $plotW + 8 }}" y="{{ round($gridY + 4, 2) }}" text-anchor="start" font-size="10" fill="var(--muted)" direction="ltr">
                {{ $trendMax > 0 ? $compactToman($gridValue) : '۰' }}
              </text>
            @endfor

            {{-- bars --}}
            @foreach($trendPoints as $i => $point)
              @php
                $revenue = (float) $point['revenue'];
                $positiveHeight = $revenue > 0 ? max(1.5, ($revenue / $scaleMax) * $plotH) : 0.0;
                $negativeHeight = $revenue < 0 ? min(14.0, max(2.0, (abs($revenue) / $scaleMax) * $plotH)) : 0.0;
                $xCenter = $padLeft + $plotW - (($i + 0.5) * $step);
                $barX = $xCenter - ($barW / 2);
                $tooltip = 'از ' . $point['label']
                  . ((int) ($trend['bucket_days'] ?? 1) > 1 ? ' تا ' . $point['label_end'] : '')
                  . ' — درآمد خالص: ' . $toman($revenue) . ' تومان'
                  . ' — نوبت‌ها: ' . $pd(number_format((int) $point['appointments'], 0, '.', '٬'));
              @endphp

              @if($revenue > 0)
                <rect x="{{ round($barX, 2) }}"
                      y="{{ round($baselineY - $positiveHeight, 2) }}"
                      width="{{ round($barW, 2) }}"
                      height="{{ round($positiveHeight, 2) }}"
                      rx="3"
                      fill="var(--accent)"
                      opacity="0.82">
                  <title>{{ $tooltip }}</title>
                </rect>
              @elseif($revenue < 0)
                <rect x="{{ round($barX, 2) }}"
                      y="{{ $baselineY }}"
                      width="{{ round($barW, 2) }}"
                      height="{{ round($negativeHeight, 2) }}"
                      rx="2"
                      fill="var(--danger-fg)"
                      opacity="0.75">
                  <title>{{ $tooltip }}</title>
                </rect>
              @endif

              @if($i % $labelEvery === 0)
                <text x="{{ round($xCenter, 2) }}" y="{{ $chartH - 12 }}" text-anchor="middle" font-size="10" fill="var(--muted)" direction="ltr">{{ $pd($point['label']) }}</text>
              @endif
            @endforeach

            @if($trendMax <= 0)
              <text x="{{ round($padLeft + ($plotW / 2), 2) }}" y="{{ round($padTop + ($plotH / 2), 2) }}" text-anchor="middle" font-size="13" fill="var(--muted)">
                در این بازه تراکنش موفقی ثبت نشده است.
              </text>
            @endif
          </svg>
        </div>

        <div class="d-flex flex-wrap justify-content-between gap-2 mt-3 pt-2 border-top small">
          <span class="text-muted">جمع درآمد خالص بازه: <strong class="text-dark">{{ $toman($trendTotal) }} تومان</strong></span>
          <span class="text-muted">میانگین روزانه: <strong class="text-dark">{{ $toman($trend['average_daily'] ?? 0) }} تومان</strong></span>
          <span class="text-muted">
            بیشترین درآمد:
            @if($peakPositive)
              <strong class="text-dark">{{ $toman($peak['revenue']) }} تومان</strong>
              ({{ $pd($peak['label']) }})
            @else
              <strong class="text-dark">—</strong>
            @endif
          </span>
        </div>
      </div>
    </div>

    {{-- Composition & rates --}}
    <div class="col-12 col-xl-4">
      <div class="surface-card h-100">
        <div class="surface-card-header">
          <h2 class="surface-card-title">ترکیب منبع رزرو و نرخ‌ها</h2>
        </div>

        @foreach($sourceBreakdown as $source)
          <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center small mb-1">
              <span class="fw-semibold">{{ $source['label'] }}</span>
              <span class="text-muted">{{ $pd(number_format($source['count'], 0, '.', '٬')) }} نوبت · {{ $pctLabel($source['share']) }}</span>
            </div>
            <div class="report-progress">
              <span class="{{ $source['class'] }}" style="width: {{ max(0, min(100, (float) $source['share'])) }}%"></span>
            </div>
          </div>
        @endforeach

        <div class="report-legend mb-3">
          <span><span class="report-legend-dot" style="background: var(--accent);"></span>رزرو آنلاین</span>
          <span><span class="report-legend-dot" style="background: var(--info-fg);"></span>حضوری / تلفنی</span>
          <span><span class="report-legend-dot" style="background: var(--muted);"></span>سایر</span>
        </div>

        <hr class="my-3">

        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center small mb-1">
            <span class="fw-semibold">نرخ لغو نوبت</span>
            <span class="text-muted">{{ $pctLabel($kpis['cancel_rate']) }}</span>
          </div>
          <div class="report-progress">
            <span class="is-danger" style="width: {{ max(0, min(100, (float) $kpis['cancel_rate'])) }}%"></span>
          </div>
        </div>

        <div class="mb-3">
          <div class="d-flex justify-content-between align-items-center small mb-1">
            <span class="fw-semibold">نرخ عدم مراجعه</span>
            <span class="text-muted">{{ $pctLabel($kpis['no_show_rate']) }}</span>
          </div>
          <div class="report-progress">
            <span class="is-warn" style="width: {{ max(0, min(100, (float) $kpis['no_show_rate'])) }}%"></span>
          </div>
        </div>

        <div class="mb-0">
          <div class="d-flex justify-content-between align-items-center small mb-1">
            <span class="fw-semibold">نرخ تکمیل نوبت‌ها</span>
            <span class="text-muted">
              {{ $kpis['appointments_total'] > 0 ? $pctLabel(round($kpis['appointments_completed'] / max(1, $kpis['appointments_total']) * 100, 1)) : $pctLabel(0) }}
            </span>
          </div>
          <div class="report-progress">
            <span class="is-ok" style="width: {{ $kpis['appointments_total'] > 0 ? max(0, min(100, round($kpis['appointments_completed'] / max(1, $kpis['appointments_total']) * 100, 1))) : 0 }}%"></span>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="row g-3 mb-3">
    {{-- Branch comparison --}}
    <div class="col-12 col-xl-6">
      <div class="surface-card p-0 overflow-hidden h-100">
        <div class="surface-card-header p-3 mb-0">
          <h2 class="surface-card-title">مقایسهٔ شعبه‌ها</h2>
          <span class="small text-muted">همین بازهٔ زمانی</span>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>شعبه</th>
                <th>نوبت‌ها</th>
                <th>تکمیل‌شده</th>
                <th>لغو / عدم مراجعه</th>
                <th>درآمد خالص (تومان)</th>
                <th>نرخ تکمیل</th>
              </tr>
            </thead>
            <tbody>
              @forelse($branchRows as $row)
                <tr>
                  <td>
                    <div class="fw-semibold">{{ $row['name'] }}</div>
                  </td>
                  <td>{{ $pd(number_format($row['appointments_count'], 0, '.', '٬')) }}</td>
                  <td>{{ $pd(number_format($row['completed_count'], 0, '.', '٬')) }}</td>
                  <td>
                    {{ $pd(number_format($row['cancelled_count'], 0, '.', '٬')) }}
                    <span class="text-muted">/</span>
                    {{ $pd(number_format($row['no_show_count'], 0, '.', '٬')) }}
                  </td>
                  <td class="fw-semibold">{{ $toman($row['revenue_toman']) }}</td>
                  <td>
                    <span class="status-pill {{ $row['completion_rate'] >= 70 ? 'status-ok' : ($row['completion_rate'] >= 40 ? 'status-warn' : 'status-danger') }}">
                      {{ $pctLabel($row['completion_rate']) }}
                    </span>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="6" class="text-center text-muted py-5">در این بازه داده‌ای برای شعبه‌ها ثبت نشده است.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>

    {{-- Top services --}}
    <div class="col-12 col-xl-6">
      <div class="surface-card p-0 overflow-hidden h-100">
        <div class="surface-card-header p-3 mb-0">
          <h2 class="surface-card-title">پرکارترین خدمات</h2>
          <span class="small text-muted">۱۰ خدمت اول بر اساس تعداد نوبت</span>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>خدمت</th>
                <th>تعداد نوبت</th>
                <th>سهم از نوبت‌ها</th>
                <th>تکمیل‌شده</th>
                <th>درآمد خالص (تومان)</th>
              </tr>
            </thead>
            <tbody>
              @forelse($topServices as $service)
                <tr>
                  <td class="fw-semibold">{{ $service['name'] }}</td>
                  <td>{{ $pd(number_format($service['appointments_count'], 0, '.', '٬')) }}</td>
                  <td>{{ $pctLabel($service['share']) }}</td>
                  <td>{{ $pd(number_format($service['completed_count'], 0, '.', '٬')) }}</td>
                  <td>{{ $toman($service['revenue_toman']) }}</td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="5" class="text-center text-muted py-5">در این بازه نوبتی برای خدمات ثبت نشده است.</td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  {{-- Insurance share vs patient share --}}
  <div class="surface-card">
    <div class="surface-card-header">
      <h2 class="surface-card-title">سهم بیمه در برابر سهم بیمار</h2>
      <span class="small text-muted">
        {{ $pd(number_format($insurance['appointments_count'], 0, '.', '٬')) }} نوبت لغونشده ·
        {{ $pd(number_format($insurance['insured_count'], 0, '.', '٬')) }} بیمه‌دار ·
        {{ $pd(number_format($insurance['uninsured_count'], 0, '.', '٬')) }} بدون بیمه
      </span>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-12 col-md-4">
        <div class="kpi-card">
          <div class="kpi-label">مجموع مبلغ نهایی نوبت‌ها (تومان)</div>
          <div class="kpi-value" style="font-size: 21px;">{{ $toman($insurance['total_toman']) }}</div>
          <div class="kpi-meta">پس از کسر تخفیف، قبل از کسر سهم بیمه</div>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="d-flex justify-content-between align-items-center small mb-1">
          <span class="fw-semibold">سهم بیمه</span>
          <span class="text-muted">{{ $pctLabel($insurance['insurance_share_pct']) }} · {{ $toman($insurance['insurance_toman']) }} تومان</span>
        </div>
        <div class="report-progress mb-3" style="height: 12px;">
          <span class="is-info" style="width: {{ max(0, min(100, (float) $insurance['insurance_share_pct'])) }}%"></span>
        </div>

        <div class="d-flex justify-content-between align-items-center small mb-1">
          <span class="fw-semibold">سهم بیمار</span>
          <span class="text-muted">{{ $pctLabel($insurance['patient_share_pct']) }} · {{ $toman($insurance['patient_toman']) }} تومان</span>
        </div>
        <div class="report-progress" style="height: 12px;">
          <span class="is-accent" style="width: {{ max(0, min(100, (float) $insurance['patient_share_pct'])) }}%"></span>
        </div>
      </div>
      <div class="col-12 col-md-4">
        <div class="small text-muted" style="line-height: 1.9;">
          سهم بیمه از ستون <span dir="ltr">appointments.insurance_share_amount</span> و سهم بیمار از
          <span dir="ltr">final_price_snapshot − insurance_share_amount</span> محاسبه می‌شود.
          اگر برای بیمه‌ای سهم بیمه ثبت نشده باشد، همهٔ مبلغ نهایی نوبت به سهم بیمار می‌رود.
        </div>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>بیمه / بدون بیمه</th>
            <th>تعداد نوبت</th>
            <th>سهم بیمه (تومان)</th>
            <th>سهم بیمار (تومان)</th>
            <th>مجموع (تومان)</th>
            <th>سهم از کل</th>
          </tr>
        </thead>
        <tbody>
          @forelse($insurance['companies'] as $company)
            <tr>
              <td class="fw-semibold">{{ $company['name'] }}</td>
              <td>{{ $pd(number_format($company['appointments_count'], 0, '.', '٬')) }}</td>
              <td>{{ $toman($company['insurance_toman']) }}</td>
              <td>{{ $toman($company['patient_toman']) }}</td>
              <td class="fw-semibold">{{ $toman($company['total_toman']) }}</td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="report-progress flex-grow-1" style="min-width: 60px;">
                    <span class="is-neutral" style="width: {{ max(0, min(100, (float) $company['share'])) }}%"></span>
                  </div>
                  <span class="small text-muted text-nowrap">{{ $pctLabel($company['share']) }}</span>
                </div>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="6" class="text-center text-muted py-5">در این بازه نوبت لغونشده‌ای برای تفکیک بیمه ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
