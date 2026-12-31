@extends('admin.layouts.master')

@section('title', 'اتصال‌های خارجی')
@section('page_title', 'اتصال‌های خارجی (PACS / SMS / ...)')
@section('page_subtitle', 'سرویس‌های یکپارچه (external_integrations) و آخرین لاگ‌های تبادل (integration_logs) — کلیدهای رمزنگاری‌شده هیچ‌وقت نمایش داده نمی‌شوند')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };
  @endphp

  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="کل اتصال‌ها" :value="$integrations->count()" meta="سرویس‌های ثبت‌شده" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="فعال" :value="$enabledCount" meta="آمادهٔ تبادل داده" />
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="لاگ‌های نمایش‌داده‌شده" :value="$logs->count()" meta="آخرین ۳۰ تبادل" />
    </div>
  </div>

  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">سرویس‌های یکپارچه ({{ $integrations->count() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام سامانه</th>
            <th>نوع یکپارچه‌سازی</th>
            <th>آدرس پایه</th>
            <th>فعال</th>
            <th>آخرین موفقیت</th>
            <th>تعداد لاگ</th>
          </tr>
        </thead>
        <tbody>
          @forelse($integrations as $integration)
            <tr>
              <td class="fw-semibold">{{ $integration->system_name }}</td>
              <td dir="ltr"><small>{{ $integration->integration_type }}</small></td>
              <td dir="ltr">
                @if($integration->base_url)
                  <small>{{ $integration->base_url }}</small>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td>
                @if($integration->is_enabled)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td>{{ $formatDate($integration->last_success_at) }}</td>
              <td>{{ $integration->integration_logs_count }}</td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="6" class="text-center text-muted py-4">هنوز اتصال خارجی ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  <div class="surface-card p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">آخرین لاگ‌های تبادل ({{ $logs->count() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>زمان</th>
            <th>سامانه</th>
            <th>جهت</th>
            <th>رویداد</th>
            <th>مرجع خارجی</th>
            <th>وضعیت</th>
            <th>خطا</th>
          </tr>
        </thead>
        <tbody>
          @forelse($logs as $log)
            <tr>
              <td>{{ $formatDate($log->created_at) }}</td>
              <td>{{ $log->external_integration->system_name ?? '—' }}</td>
              <td>
                @if($log->direction === 'outbound')
                  <span class="status-pill status-neutral">خروجی</span>
                @else
                  <span class="status-pill status-info">ورودی</span>
                @endif
              </td>
              <td dir="ltr"><small>{{ $log->event }}</small></td>
              <td dir="ltr"><small>{{ $log->external_reference ?: '—' }}</small></td>
              <td><x-admin.status-badge :status="$log->status" type="integration" /></td>
              <td>
                @if($log->error_message)
                  <small class="text-danger">{{ \Illuminate\Support\Str::limit($log->error_message, 70) }}</small>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-4">هنوز لاگی ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
