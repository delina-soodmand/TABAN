@extends('admin.layouts.master')

@section('title', 'لاگ حسابرسی')
@section('page_title', 'لاگ حسابرسی (Audit Logs)')
@section('page_subtitle', 'همهٔ رویدادهای مهم پرسنل: ورود و خروج، تغییر وضعیت نوبت، ثبت پرداخت، استرداد، انتشار جواب، آپلود و دانلود فایل‌ها')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i:s') {
      if (! $value) {
        return '—';
      }

      $carbon = $value instanceof \Carbon\CarbonInterface ? $value : \Carbon\Carbon::parse($value);

      return function_exists('verta') ? verta($carbon)->format($format) : $carbon->format($format);
    };

    $prettyJson = function ($value): string {
      if ($value === null) {
        return '—';
      }

      $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

      return $encoded === false ? '—' : $encoded;
    };
  @endphp

  <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label for="audit-action" class="form-label small text-muted mb-1">اکشن (action)</label>
        <input type="text"
               id="audit-action"
               name="action"
               value="{{ $action }}"
               class="form-control"
               list="audit-action-list"
               dir="ltr"
               placeholder="مثلاً appointment.status_changed">
        <datalist id="audit-action-list">
          @foreach($actionOptions as $actionOption)
            <option value="{{ $actionOption }}"></option>
          @endforeach
        </datalist>
      </div>
      <div class="col-12 col-md-3">
        <label for="audit-staff" class="form-label small text-muted mb-1">پرسنل (actor)</label>
        <select id="audit-staff" name="staff_user_id" class="form-select">
          <option value="">همه پرسنل</option>
          @foreach($staffOptions as $staffOption)
            <option value="{{ $staffOption->id }}" @selected((int) $staffUserId === (int) $staffOption->id)>{{ $staffOption->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label for="audit-from" class="form-label small text-muted mb-1">از تاریخ</label>
        <input type="text" id="audit-from" name="date_from" value="{{ $dateFrom }}" class="form-control" dir="ltr" placeholder="2026-12-01">
      </div>
      <div class="col-6 col-md-2">
        <label for="audit-to" class="form-label small text-muted mb-1">تا تاریخ</label>
        <input type="text" id="audit-to" name="date_to" value="{{ $dateTo }}" class="form-control" dir="ltr" placeholder="2026-12-31">
      </div>
      <div class="col-12 col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال</button>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>زمان</th>
            <th>اکشن</th>
            <th>پرسنل</th>
            <th>بیمار</th>
            <th>موجودیت</th>
            <th>IP</th>
            <th>جزئیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($logs as $log)
            <tr>
              <td class="text-nowrap">{{ $formatDate($log->created_at) }}</td>
              <td dir="ltr"><span class="status-pill status-neutral">{{ $log->action }}</span></td>
              <td>
                @if($log->staff_user)
                  {{ $log->staff_user->name }}
                @else
                  <span class="text-muted">سیستم / مهمان</span>
                @endif
              </td>
              <td>
                @if($log->patient)
                  <a href="{{ route('admin.patients.show', $log->patient) }}">{{ $log->patient->first_name }} {{ $log->patient->last_name }}</a>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td>
                @if($log->auditable_type)
                  <div dir="ltr"><small>{{ class_basename($log->auditable_type) }}#{{ $log->auditable_id }}</small></div>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td dir="ltr"><small>{{ $log->ip_address ?: '—' }}</small></td>
              <td>
                @if($log->old_values || $log->new_values)
                  <details>
                    <summary class="small" style="cursor: pointer;">مقادیر</summary>
                    @if($log->old_values)
                      <div class="text-muted small mt-1">قبل:</div>
                      <pre class="small mb-1" dir="ltr" style="white-space: pre-wrap;">{{ $prettyJson($log->old_values) }}</pre>
                    @endif
                    @if($log->new_values)
                      <div class="text-muted small mt-1">بعد:</div>
                      <pre class="small mb-1" dir="ltr" style="white-space: pre-wrap;">{{ $prettyJson($log->new_values) }}</pre>
                    @endif
                  </details>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">لاگی با این فیلتر پیدا نشد.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($logs, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $logs->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
