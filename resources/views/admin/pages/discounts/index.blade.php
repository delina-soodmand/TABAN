@extends('admin.layouts.master')

@section('title', 'کدهای تخفیف')
@section('page_title', 'مدیریت کدها و قواعد تخفیف')
@section('page_subtitle', 'تخفیف رزرو آنلاین، کدهای کوپن، باشگاه وفاداری و تخفیف خدمت — ثبت، ویرایش، فعال/غیرفعال‌سازی و پیگیری استفاده‌ها')

@section('page_actions')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission')
      && ($staff->hasPermission('settings.manage') || $staff->hasPermission('services.manage'));
  @endphp
  @if($canManage)
    <a href="{{ route('admin.discounts.create') }}" class="btn btn-taban-primary">+ تخفیف جدید</a>
  @endif
@endsection

@section('content')
  @php
    $formatNumber = function ($value, int $decimals = 0) {
      return \App\Support\Money::toPersianDigits(number_format((float) $value, $decimals, '٫', '٬'));
    };

    $tomanLabel = fn ($rial) => \App\Support\Money::tomanLabel($rial);

    $now = \Carbon\Carbon::now();

    $statusOf = function ($discount) use ($now) {
      if (! $discount->is_active) {
        return ['غیرفعال', 'status-neutral'];
      }

      if ($discount->starts_at && $discount->starts_at->isFuture()) {
        return ['زمان‌بندی‌شده', 'status-warn'];
      }

      if ($discount->ends_at && $discount->ends_at->isPast()) {
        return ['منقضی', 'status-danger'];
      }

      return ['فعال', 'status-ok'];
    };

    $valueLabel = function ($discount) use ($formatNumber, $tomanLabel) {
      if ($discount->discount_type === 'percentage') {
        $decimals = abs((float) $discount->value - round((float) $discount->value)) > 0.001 ? 2 : 0;

        return $formatNumber($discount->value, $decimals) . '٪';
      }

      return $tomanLabel($discount->value);
    };

    $dateRangeLabel = function ($discount) {
      $from = $discount->starts_at ? \App\Support\JalaliDate::label($discount->starts_at, 'Y/m/d') : 'بدون محدودیت';
      $to = $discount->ends_at ? \App\Support\JalaliDate::label($discount->ends_at, 'Y/m/d') : 'بدون محدودیت';

      return $from . ' تا ' . $to;
    };

    $statusFilters = [
      '' => 'همه',
      'active' => 'فعال',
      'inactive' => 'غیرفعال',
      'upcoming' => 'زمان‌بندی‌شده',
      'expired' => 'منقضی',
    ];
  @endphp

  {{-- KPI Row --}}
  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="کل تخفیف‌ها" :value="$formatNumber($kpis['total'] ?? 0)" meta="همهٔ قواعد ثبت‌شده" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="تخفیف‌های فعال" :value="$formatNumber($kpis['active'] ?? 0)" meta="در بازهٔ اعتبار و is_active" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="تعداد استفاده (Redemption)" :value="$formatNumber($kpis['redemptions'] ?? 0)" meta="مجموع ردیف‌های discount_redemptions" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="مجموع تخفیف داده‌شده" :value="$tomanLabel($kpis['discount_given_rial'] ?? 0)" meta="جمع مبلغ تخفیف استفاده‌شده‌ها" />
    </div>
  </div>

  {{-- Status pills --}}
  <div class="filter-pills mb-3">
    @foreach($statusFilters as $value => $label)
      <a href="{{ request()->fullUrlWithQuery(['status' => $value !== '' ? $value : null, 'page' => null]) }}"
         class="filter-pill {{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  {{-- Filters --}}
  <form method="GET" action="{{ route('admin.discounts.index') }}" class="surface-card mb-3">
    @if($status !== '')
      <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label for="discount-q" class="form-label small text-muted mb-1">جستجو</label>
        <input type="text"
               id="discount-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="نام تخفیف یا کد کوپن (مثلاً NOWRUZ25)">
      </div>
      <div class="col-12 col-md-3">
        <label for="discount-applies" class="form-label small text-muted mb-1">محدودهٔ کاربرد</label>
        <select id="discount-applies" name="applies_to" class="form-select">
          <option value="">همه کاربردها</option>
          @foreach($appliesToLabels as $value => $label)
            <option value="{{ $value }}" @selected($appliesTo === $value)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary flex-grow-1">اعمال فیلتر</button>
        <a href="{{ route('admin.discounts.index') }}" class="btn btn-taban-soft">بازنشانی</a>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>تخفیف</th>
            <th>محدودهٔ کاربرد</th>
            <th>مقدار تخفیف</th>
            <th>بازهٔ اعتبار</th>
            <th>استفاده</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($discounts as $discount)
            @php
              [$statusLabel, $statusClass] = $statusOf($discount);
              $usedCount = (int) ($discount->redemptions_count ?? 0);
              $usedAmountRial = (float) ($discount->redeemed_amount_rial ?? 0);
            @endphp
            <tr>
              <td>
                <div class="fw-semibold">{{ $discount->name }}</div>
                <div class="small text-muted">
                  @if($discount->code)
                    <span dir="ltr" class="fw-bold">{{ $discount->code }}</span>
                  @else
                    قاعدهٔ خودکار (بدون کد)
                  @endif
                  <span class="mx-1">·</span>
                  @if($discount->service)
                    خدمت: {{ $discount->service->name }}
                  @elseif($discount->service_category)
                    دسته: {{ $discount->service_category->name }}
                  @else
                    همهٔ خدمات
                  @endif
                </div>
              </td>
              <td>
                <span class="status-pill status-info">{{ $appliesToLabels[$discount->applies_to] ?? $discount->applies_to }}</span>
              </td>
              <td>
                <div class="fw-semibold">{{ $valueLabel($discount) }}</div>
                <div class="small text-muted">{{ $discountTypeLabels[$discount->discount_type] ?? $discount->discount_type }}</div>
                @if($discount->max_discount_amount !== null)
                  <div class="small text-muted">سقف: {{ $tomanLabel($discount->max_discount_amount) }}</div>
                @endif
              </td>
              <td class="small">
                <div>{{ $dateRangeLabel($discount) }}</div>
              </td>
              <td>
                <div class="fw-semibold">
                  {{ $formatNumber($usedCount) }}@if($discount->usage_limit !== null) / {{ $formatNumber($discount->usage_limit) }}@endif
                </div>
                <div class="small text-muted">{{ $tomanLabel($usedAmountRial) }} تخفیف داده‌شده</div>
              </td>
              <td>
                <span class="status-pill {{ $statusClass }}">{{ $statusLabel }}</span>
              </td>
              <td class="text-end text-nowrap">
                <a href="{{ route('admin.discounts.show', $discount) }}" class="btn btn-taban-soft btn-sm py-1 px-2">نمایش</a>
                @if($canManage)
                  <a href="{{ route('admin.discounts.edit', $discount) }}" class="btn btn-taban-soft btn-sm py-1 px-2">ویرایش</a>
                  <form method="POST" action="{{ route('admin.discounts.toggle-active', $discount) }}" class="d-inline">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                      {{ $discount->is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }}
                    </button>
                  </form>
                  @if($usedCount === 0)
                    <form method="POST"
                          action="{{ route('admin.discounts.destroy', $discount) }}"
                          class="d-inline"
                          onsubmit="return confirm('این تخفیف حذف شود؟ این عمل قابل بازگشت نیست.');">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف</button>
                    </form>
                  @else
                    <span class="d-inline-block" tabindex="0" title="این تخفیف سابقهٔ استفاده دارد و قابل حذف نیست">
                      <button type="button" class="btn btn-taban-soft btn-sm py-1 px-2 text-muted" disabled>حذف</button>
                    </span>
                  @endif
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">تخفیفی با این فیلترها پیدا نشد.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($discounts, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $discounts->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
