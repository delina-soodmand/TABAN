@extends('admin.layouts.master')

@section('title', 'گزارش حسابرسی')
@section('page_title', 'گزارش حسابرسی (Audit Logs)')
@section('page_subtitle', 'رویدادهای پرسنل و بیماران را با نوع عملیات، پرسنل، شعبه یا تاریخ شمسی فیلتر کنید؛ تغییرات هر رویداد را در جدول «قبل از عملیات / بعد از عملیات» ببینید.')

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
  <style>
    .audit-filters { margin-block-end: 24px; }
    .audit-events-title { padding: 16px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .audit-event { border-block-start: 1px solid var(--line); }
    .audit-event > summary {
      display: grid;
      grid-template-columns: minmax(12rem, 1.4fr) repeat(3, minmax(0, 1fr)) auto;
      align-items: center;
      gap: 8px 16px;
      padding: 14px 16px;
      cursor: pointer;
      list-style: none;
      overflow-wrap: anywhere;
      user-select: none;
    }
    .audit-event > summary::-webkit-details-marker { display: none; }
    .audit-event > summary:hover,
    .audit-event[open] > summary { background: var(--soft); }
    .audit-event-name { font-weight: 700; }
    .audit-meta { color: var(--secondary); font-size: .875rem; }
    .audit-detail-label { color: var(--accent); font-weight: 600; white-space: nowrap; }
    .audit-detail-label::after { content: " +"; }
    .audit-event[open] .audit-detail-label::after { content: " −"; }
    .audit-event-details { padding: 12px 16px 16px; }
    .audit-context {
      display: flex;
      flex-wrap: wrap;
      gap: 8px 24px;
      margin-block-end: 10px;
      color: var(--secondary);
      font-size: .875rem;
    }
    .audit-changes-wrap { min-inline-size: 0; overflow-x: auto; }
    .audit-changes { inline-size: 100%; table-layout: fixed; overflow-wrap: anywhere; }
    .audit-changes thead th { white-space: normal; }
    .audit-changes :is(th, td):first-child { width: 28%; }
    .audit-changes tbody th { font-weight: 600; padding: 12px 14px; }
    .audit-changes td { vertical-align: top; }
    .audit-changes :is(th, td, bdi) { white-space: normal; overflow-wrap: anywhere; }
    .audit-field-name {
      display: block;
      color: var(--muted);
      font-size: 11px;
      font-weight: 400;
      margin-top: 2px;
    }
    .audit-branch-label { display: block; margin-block-start: 3px; font-weight: 600; }
    @media (max-width: 850px) {
      .audit-event > summary { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
      .audit-event-name { grid-column: 1 / -1; }
    }
    @media (max-width: 480px) {
      .audit-changes thead th,
      .audit-changes tbody :is(th, td) { padding: 8px 5px; }
    }
  </style>
@endpush

@section('page_actions')
  @if(Route::has('admin.exports.audit-logs'))
    <a href="{{ route('admin.exports.audit-logs', $exportQuery) }}" class="btn btn-taban-soft">خروجی اکسل (CSV)</a>
  @endif
@endsection

@section('content')
  @php
    $pd = fn ($value) => \App\Support\PersianDigits::toPersian((string) $value);
  @endphp

  <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="surface-card audit-filters" autocomplete="off">
    <div class="row g-3 align-items-end">
      <div class="col-12 col-sm-6 col-xl-3">
        <label for="audit-branch" class="form-label small text-muted mb-1">شعبه</label>
        <select id="audit-branch" name="branch" class="form-select">
          <option value="">همهٔ رویدادها</option>
          @foreach($branches as $branchOption)
            <option value="{{ $branchOption->id }}" @selected($branch === (string) $branchOption->id)>{{ $branchOption->name }}</option>
          @endforeach
          <option value="general" @selected($branch === 'general')>رویدادهای عمومی یا بدون شعبه</option>
        </select>
      </div>

      <div class="col-12 col-sm-6 col-xl-3">
        <label for="audit-action" class="form-label small text-muted mb-1">نوع عملیات</label>
        <select id="audit-action" name="action" class="form-select">
          <option value="">همهٔ عملیات‌ها</option>
          @foreach($actionOptions as $actionOption)
            <option value="{{ $actionOption }}" @selected($action === $actionOption)>
              @if(isset($actionLabels[$actionOption]))
                {{ $actionLabels[$actionOption] }} — {{ $actionOption }}
              @else
                {{ $actionOption }}
              @endif
            </option>
          @endforeach
        </select>
      </div>

      <div class="col-12 col-sm-6 col-xl-2">
        <label for="audit-staff" class="form-label small text-muted mb-1">پرسنل</label>
        <select id="audit-staff" name="staff_user_id" class="form-select">
          <option value="">همهٔ پرسنل</option>
          @foreach($staffOptions as $staffOption)
            <option value="{{ $staffOption->id }}" @selected($staffUserId !== null && (int) $staffUserId === (int) $staffOption->id)>{{ $staffOption->name }}</option>
          @endforeach
        </select>
      </div>

      <div class="col-6 col-xl-2">
        <label for="audit-from-jalali" class="form-label small text-muted mb-1">از تاریخ — شمسی</label>
        <input type="text"
               id="audit-from-jalali"
               name="date_from_jalali"
               value="{{ $dateFromJalali }}"
               class="form-control jalali-picker-input"
               data-jalali-picker
               data-target="#audit-from"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="audit-from" name="date_from" value="{{ $dateFrom }}">
      </div>

      <div class="col-6 col-xl-2">
        <label for="audit-to-jalali" class="form-label small text-muted mb-1">تا تاریخ — شمسی</label>
        <input type="text"
               id="audit-to-jalali"
               name="date_to_jalali"
               value="{{ $dateToJalali }}"
               class="form-control jalali-picker-input"
               data-jalali-picker
               data-target="#audit-to"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="audit-to" name="date_to" value="{{ $dateTo }}">
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 align-items-center mt-3">
      <button type="submit" class="btn btn-taban-primary">اعمال فیلترها</button>
      <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-taban-soft">بازنشانی</a>
      <span class="small text-muted">تاریخ‌ها شمسی هستند و سرور تاریخ میلادی را هم می‌پذیرد. نشانی IP در این جدول نمایش داده نمی‌شود.</span>
    </div>
  </form>

  <section class="surface-card p-0 audit-events" aria-labelledby="audit-events-title">
    <h2 id="audit-events-title" class="surface-card-title audit-events-title">
      رویدادهای ثبت‌شده
      <span class="status-pill status-neutral">{{ $pd($logs->total()) }}</span>
      <span class="small text-muted fw-normal">صفحهٔ {{ $pd($logs->currentPage()) }} از {{ $pd(max(1, $logs->lastPage())) }}</span>
    </h2>

    @forelse($logs as $log)
      <details class="audit-event">
        <summary>
          <span class="audit-event-name" title="{{ $log->action }}">{{ $log->action_label }}</span>

          <span class="audit-meta">
            @if($log->staff_user)
              {{ $log->staff_user->name }}
            @else
              سیستم / مهمان
            @endif
            <span class="audit-branch-label">{{ $log->branch_label }}</span>
          </span>

          <span class="audit-meta">
            {{ $log->entity_label }}
            @if($log->patient)
              <span class="d-block">
                بیمار:
                @if(method_exists($log->patient, 'trashed') && $log->patient->trashed())
                  {{ $log->patient->first_name }} {{ $log->patient->last_name }}
                  <span class="text-muted">(حذف‌شده)</span>
                @else
                  <a href="{{ route('admin.patients.show', $log->patient) }}" class="fw-semibold">
                    {{ $log->patient->first_name }} {{ $log->patient->last_name }}
                  </a>
                @endif
              </span>
            @endif
          </span>

          <time class="audit-meta" datetime="{{ $log->created_at_iso }}"><bdi>{{ $log->created_at_jalali }}</bdi></time>

          <span class="audit-detail-label">جزئیات</span>
        </summary>

        <div class="audit-event-details">
          <div class="audit-context">
            <span>شناسهٔ رویداد: <bdi>#{{ $pd($log->id) }}</bdi></span>
            <span>موجودیت: {{ $log->entity_label }}</span>
            <span>پرسنل: {{ $log->staff_user->name ?? 'سیستم / مهمان' }}</span>
            <span>شعبه: {{ $log->branch_label }}</span>
            @if($log->patient_id)
              <span>شناسهٔ بیمار: <bdi>#{{ $pd($log->patient_id) }}</bdi></span>
            @endif
          </div>

          @if(count($log->changes) > 0)
            <div class="audit-changes-wrap">
              <table class="table taban-table audit-changes">
                <caption class="visually-hidden">مقایسهٔ اطلاعات رویداد: فیلد، قبل از عملیات، بعد از عملیات</caption>
                <thead>
                  <tr>
                    <th scope="col">فیلد</th>
                    <th scope="col">قبل از عملیات</th>
                    <th scope="col">بعد از عملیات</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach($log->changes as $change)
                    <tr>
                      <th scope="row" title="{{ $change['key'] }}">
                        {{ $change['label'] }}
                        @if($change['label'] !== $change['key'])
                          <span class="audit-field-name" dir="ltr">{{ $change['key'] }}</span>
                        @endif
                      </th>
                      <td><bdi style="white-space: pre-wrap;">{{ $change['old'] }}</bdi></td>
                      <td><bdi style="white-space: pre-wrap;">{{ $change['new'] }}</bdi></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          @else
            <div class="text-muted small">برای این رویداد جزئیات قبل/بعد ثبت نشده است.</div>
          @endif
        </div>
      </details>
    @empty
      <div class="p-5 text-center text-muted">لاگی با این فیلتر پیدا نشد.</div>
    @endforelse

    @if(method_exists($logs, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $logs->withQueryString()->links() }}
      </div>
    @endif
  </section>
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
