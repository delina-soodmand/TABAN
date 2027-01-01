@extends('admin.layouts.master')

@section('title', 'جزئیات تخفیف')
@section('page_title', 'جزئیات تخفیف: ' . $discount->name)
@section('page_subtitle', 'مشخصات کامل قاعدهٔ تخفیف و فهرست استفاده‌های ثبت‌شده (discount_redemptions)')

@section('page_actions')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission')
      && ($staff->hasPermission('settings.manage') || $staff->hasPermission('services.manage'));
    $redemptionsCount = (int) ($summary['redemptions_count'] ?? 0);
  @endphp

  @if($canManage)
    <a href="{{ route('admin.discounts.edit', $discount) }}" class="btn btn-taban-primary">ویرایش تخفیف</a>
    <form method="POST" action="{{ route('admin.discounts.toggle-active', $discount) }}" class="d-inline">
      @csrf
      @method('PATCH')
      <button type="submit" class="btn btn-taban-soft">{{ $discount->is_active ? 'غیرفعال‌کردن' : 'فعال‌کردن' }}</button>
    </form>
    @if($redemptionsCount === 0)
      <form method="POST"
            action="{{ route('admin.discounts.destroy', $discount) }}"
            class="d-inline"
            onsubmit="return confirm('این تخفیف حذف شود؟ این عمل قابل بازگشت نیست.');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-taban-soft text-danger">حذف تخفیف</button>
      </form>
    @endif
  @endif
  <a href="{{ route('admin.discounts.index') }}" class="btn btn-taban-soft">بازگشت به فهرست</a>
@endsection

@section('content')
  @php
    $formatNumber = function ($value, int $decimals = 0) {
      return \App\Support\Money::toPersianDigits(number_format((float) $value, $decimals, '٫', '٬'));
    };

    $tomanLabel = fn ($rial) => \App\Support\Money::tomanLabel($rial);

    $statusOf = function ($discount) {
      $now = \Carbon\Carbon::now();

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

    [$statusLabel, $statusClass] = $statusOf($discount);

    $valueLabel = $discount->discount_type === 'percentage'
      ? $formatNumber($discount->value, abs((float) $discount->value - round((float) $discount->value)) > 0.001 ? 2 : 0) . '٪'
      : $tomanLabel($discount->value);
  @endphp

  {{-- KPI Row --}}
  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="تعداد استفاده" :value="$formatNumber($summary['redemptions_count'] ?? 0)" :meta="$discount->usage_limit !== null ? 'از سقف ' . $formatNumber($discount->usage_limit) . ' بار' : 'سقف استفاده: نامحدود'" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="بیماران استفاده‌کننده" :value="$formatNumber($summary['redemptions_patients_count'] ?? 0)" meta="تعداد بیمار متمایز" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="مجموع تخفیف داده‌شده" :value="$tomanLabel($summary['redemptions_total_rial'] ?? 0)" meta="جمع discount_redemptions.discount_amount" />
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
      <x-admin.kpi-card label="وضعیت فعلی" :value="$statusLabel" :meta="$discount->code ? 'کد کوپن: ' . $discount->code : 'قاعدهٔ خودکار بدون کد'" />
    </div>
  </div>

  <div class="row g-3">
    {{-- Summary --}}
    <div class="col-12 col-xl-5">
      <div class="surface-card h-100">
        <div class="surface-card-header">
          <h2 class="surface-card-title">مشخصات تخفیف</h2>
          <span class="status-pill {{ $statusClass }}">{{ $statusLabel }}</span>
        </div>

        <table class="table taban-table mb-0">
          <tbody>
            <tr>
              <th class="text-muted fw-normal" style="width: 42%;">نام تخفیف</th>
              <td class="fw-semibold">{{ $discount->name }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">کد کوپن</th>
              <td>
                @if($discount->code)
                  <span dir="ltr" class="fw-bold">{{ $discount->code }}</span>
                @else
                  <span class="text-muted">— (قاعدهٔ خودکار)</span>
                @endif
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">محدودهٔ کاربرد</th>
              <td>{{ $appliesToLabels[$discount->applies_to] ?? $discount->applies_to }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">نوع و مقدار</th>
              <td>
                {{ $valueLabel }}
                <span class="text-muted small">({{ $discountTypeLabels[$discount->discount_type] ?? $discount->discount_type }})</span>
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">سقف مبلغ تخفیف</th>
              <td>{{ $discount->max_discount_amount !== null ? $tomanLabel($discount->max_discount_amount) : '—' }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">حداقل مبلغ سفارش</th>
              <td>{{ $discount->min_order_amount !== null ? $tomanLabel($discount->min_order_amount) : '—' }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">دستهٔ خدمت</th>
              <td>{{ $discount->service_category?->name ?? 'همهٔ دسته‌ها' }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">خدمت</th>
              <td>{{ $discount->service?->name ?? 'همهٔ خدمات' }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">شروع اعتبار</th>
              <td>
                @if($discount->starts_at)
                  {{ \App\Support\JalaliDate::label($discount->starts_at, 'Y/m/d H:i') }}
                @else
                  <span class="text-muted">بدون محدودیت</span>
                @endif
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">پایان اعتبار</th>
              <td>
                @if($discount->ends_at)
                  {{ \App\Support\JalaliDate::label($discount->ends_at, 'Y/m/d H:i') }}
                @else
                  <span class="text-muted">بدون محدودیت</span>
                @endif
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">سقف کل استفاده</th>
              <td>{{ $discount->usage_limit !== null ? $formatNumber($discount->usage_limit) . ' بار' : 'نامحدود' }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">سقف استفادهٔ هر بیمار</th>
              <td>{{ $discount->per_patient_limit !== null ? $formatNumber($discount->per_patient_limit) . ' بار' : 'نامحدود' }}</td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">فعال بودن</th>
              <td>
                <span class="status-pill {{ $discount->is_active ? 'status-ok' : 'status-neutral' }}">
                  {{ $discount->is_active ? 'فعال' : 'غیرفعال' }}
                </span>
              </td>
            </tr>
            <tr>
              <th class="text-muted fw-normal">تاریخ ثبت / آخرین ویرایش</th>
              <td class="small">
                {{ $discount->created_at ? \App\Support\JalaliDate::label($discount->created_at, 'Y/m/d H:i') : '—' }}
                <span class="text-muted">/</span>
                {{ $discount->updated_at ? \App\Support\JalaliDate::label($discount->updated_at, 'Y/m/d H:i') : '—' }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    {{-- Redemptions --}}
    <div class="col-12 col-xl-7">
      <div class="surface-card p-0 overflow-hidden h-100">
        <div class="surface-card-header p-3 mb-0">
          <h2 class="surface-card-title">استفاده‌های ثبت‌شده ({{ $formatNumber($summary['redemptions_count'] ?? 0) }})</h2>
          <span class="small text-muted">هر ردیف = یک بار اعمال این تخفیف روی نوبت</span>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>بیمار</th>
                <th>کد نوبت</th>
                <th>مبلغ تخفیف</th>
                <th>تاریخ استفاده</th>
              </tr>
            </thead>
            <tbody>
              @forelse($redemptions as $redemption)
                @php
                  $patient = $redemption->patient;
                  $appointment = $redemption->appointment;
                @endphp
                <tr>
                  <td>
                    @if($patient)
                      @if(method_exists($patient, 'trashed') && $patient->trashed())
                        <span class="fw-semibold">{{ $patient->first_name }} {{ $patient->last_name }}</span>
                        <span class="small text-muted">(حذف‌شده)</span>
                      @else
                        <a href="{{ route('admin.patients.show', $patient) }}" class="fw-semibold">
                          {{ $patient->first_name }} {{ $patient->last_name }}
                        </a>
                      @endif
                      <div class="small text-muted" dir="ltr">{{ $patient->phone }}</div>
                    @else
                      <span class="text-muted">بیمار حذف‌شده</span>
                    @endif
                  </td>
                  <td>
                    @if($appointment)
                      <a href="{{ route('admin.appointments.show', $appointment) }}" class="fw-bold" dir="ltr">{{ $appointment->booking_code }}</a>
                      <div class="small text-muted">{{ $appointment->starts_at ? \App\Support\JalaliDate::label($appointment->starts_at, 'Y/m/d H:i') : '—' }}</div>
                    @else
                      <span class="text-muted">—</span>
                    @endif
                  </td>
                  <td class="fw-semibold">{{ $tomanLabel($redemption->discount_amount) }}</td>
                  <td class="text-nowrap">
                    {{ $redemption->redeemed_at ? \App\Support\JalaliDate::label($redemption->redeemed_at, 'Y/m/d H:i') : '—' }}
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="4" class="text-center text-muted py-5">
                    هنوز هیچ‌کس از این تخفیف استفاده نکرده است.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        @if(method_exists($redemptions, 'links'))
          <div class="p-3 border-top d-flex justify-content-center">
            {{ $redemptions->withQueryString()->links() }}
          </div>
        @endif
      </div>
    </div>
  </div>
@endsection
