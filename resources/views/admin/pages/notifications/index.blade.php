@extends('admin.layouts.master')

@section('title', 'پیامک و نوتیفیکیشن')
@section('page_title', 'پیامک و نوتیفیکیشن')
@section('page_subtitle', 'قالب‌های پیام (notification_templates) و تاریخچهٔ ارسال (notification_logs)')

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
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="در صف ارسال" :value="$statusCounts['queued'] ?? 0" meta="هنوز ارسال نشده" />
    </div>
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="ارسال شده" :value="$statusCounts['sent'] ?? 0" meta="به اپراتور تحویل شده" accent />
    </div>
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="تحویل شده" :value="$statusCounts['delivered'] ?? 0" meta="به گیرنده رسیده" />
    </div>
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="ناموفق" :value="$statusCounts['failed'] ?? 0" meta="ارسال نشده" />
    </div>
  </div>

  {{-- Templates --}}
  <div class="surface-card mb-3 p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">قالب‌های پیام ({{ $templates->count() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>کلید</th>
            <th>کانال</th>
            <th>موضوع</th>
            <th>متن</th>
            <th>ارسال‌ها</th>
            <th>وضعیت</th>
          </tr>
        </thead>
        <tbody>
          @forelse($templates as $template)
            <tr>
              <td dir="ltr"><span class="status-pill status-neutral">{{ $template->key }}</span></td>
              <td>{{ $channelLabels[$template->channel] ?? $template->channel }}</td>
              <td>{{ $template->subject ?: '—' }}</td>
              <td><small class="text-muted">{{ \Illuminate\Support\Str::limit($template->body, 90) }}</small></td>
              <td>{{ $template->notification_logs_count }}</td>
              <td>
                @if($template->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="6" class="text-center text-muted py-4">هنوز قالب پیامی ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  {{-- Logs --}}
  <div class="filter-pills mb-3">
    <a href="{{ route('admin.notifications.index') }}" class="filter-pill {{ $status === '' ? 'active' : '' }}">همه</a>
    @foreach($statusLabels as $value => $label)
      <a href="{{ route('admin.notifications.index', ['status' => $value]) }}"
         class="filter-pill {{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  <form method="GET" action="{{ route('admin.notifications.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="notif-q" class="form-label small text-muted mb-1">جستجو در ارسال‌ها</label>
        <input type="text" id="notif-q" name="q" value="{{ $search }}" class="form-control" placeholder="شماره گیرنده، متن پیام یا شناسهٔ ارسال">
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>زمان</th>
            <th>گیرنده</th>
            <th>کانال</th>
            <th>متن پیام</th>
            <th>بیمار / نوبت</th>
            <th>وضعیت</th>
            <th>خطا</th>
          </tr>
        </thead>
        <tbody>
          @forelse($logs as $log)
            <tr>
              <td>
                <div>{{ $formatDate($log->created_at, 'Y/m/d') }}</div>
                <small class="text-muted">{{ $formatDate($log->created_at, 'H:i') }}</small>
              </td>
              <td dir="ltr">{{ $log->recipient }}</td>
              <td>{{ $channelLabels[$log->channel] ?? $log->channel }}</td>
              <td><small>{{ \Illuminate\Support\Str::limit($log->message, 80) }}</small></td>
              <td>
                @if($log->patient)
                  <div class="small">{{ $log->patient->first_name }} {{ $log->patient->last_name }}</div>
                @endif
                @if($log->appointment)
                  <small class="text-muted" dir="ltr">{{ $log->appointment->booking_code }}</small>
                @endif
                @if(! $log->patient && ! $log->appointment)
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td><x-admin.status-badge :status="$log->status" type="notification" /></td>
              <td>
                @if($log->error_message)
                  <small class="text-danger">{{ \Illuminate\Support\Str::limit($log->error_message, 60) }}</small>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">ارسالی با این فیلتر پیدا نشد.</td>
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
