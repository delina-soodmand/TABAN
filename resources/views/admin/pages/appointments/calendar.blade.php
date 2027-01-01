@extends('admin.layouts.master')

@section('title', 'تقویم نوبت‌ها')
@section('page_title', 'تقویم روزانه و هفتگی نوبت‌ها')
@section('page_subtitle', 'نمای خط زمانی پذیرش بر اساس دستگاه، پزشک یا خدمت — سلول‌های آزاد برای ثبت سریع نوبت و نوبت‌های رزرو‌شده برای مشاهده جزئیات')

@section('page_actions')
  <a href="{{ route('admin.appointments.index') }}" class="btn btn-taban-soft">فهرست نوبت‌ها</a>
  @if($canCreate)
    <a href="{{ route('admin.appointments.create', array_filter(['clinic_branch_id' => $branch?->id], static fn ($v) => $v !== null && $v !== '')) }}" class="btn btn-taban-primary">+ ثبت نوبت جدید</a>
  @endif
@endsection

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
  <style>
    .cal-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
    .cal-toolbar-title { font-weight: 800; font-size: 15px; }
    .cal-scroll { max-height: 76vh; overflow: auto; }
    .cal-table { min-width: 860px; margin-bottom: 0; font-size: 12.5px; border-collapse: separate; border-spacing: 0; }
    .cal-table th, .cal-table td { border-color: var(--line) !important; vertical-align: top; }
    .cal-table thead th { position: sticky; top: 0; z-index: 3; background: var(--white); box-shadow: inset 0 -1px 0 var(--line); }
    .cal-time-col { position: sticky; inset-inline-start: 0; z-index: 4; background: var(--soft); min-width: 74px; width: 74px; text-align: center; font-weight: 600; font-size: 12px; }
    .cal-table thead .cal-time-col { z-index: 5; }
    .cal-col-head { min-width: 170px; text-align: center; padding: 8px 6px !important; }
    .cal-col-head .cal-col-meta { display: block; font-size: 10.5px; font-weight: 500; color: var(--muted); }
    .cal-cell { padding: 4px !important; min-width: 170px; height: 44px; }
    .cal-cell.is-free { background: #fbfdf9; }
    .cal-cell.is-busy { background: #f6f4f1; }
    .cal-free-link {
      display: block; text-align: center; font-size: 10.5px; font-weight: 600;
      color: var(--ok-fg); background: transparent; border: 1px dashed var(--line-strong);
      border-radius: 8px; padding: 2px 4px; opacity: .65; transition: all .15s ease;
    }
    .cal-free-link:hover { opacity: 1; background: var(--ok-bg); border-color: var(--ok-fg); color: var(--ok-fg); }
    .cal-free-label { display: block; text-align: center; font-size: 10.5px; color: var(--muted); }
    .cal-chip {
      display: block; border-radius: 8px; padding: 3px 6px; margin-bottom: 3px;
      font-size: 10.5px; line-height: 1.55; overflow: hidden; text-overflow: ellipsis;
      border: 1px solid transparent;
    }
    .cal-chip:hover { filter: brightness(.96); border-color: rgba(0, 0, 0, .08); }
    .cal-chip .cal-chip-head { display: flex; align-items: center; justify-content: space-between; gap: 4px; font-weight: 700; }
    .cal-chip .cal-chip-name { display: block; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cal-chip .cal-chip-service { display: block; opacity: .8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cal-chip.is-muted { opacity: .52; text-decoration: line-through; }
    .cal-week-table { min-width: 1120px; margin-bottom: 0; font-size: 12px; border-collapse: separate; border-spacing: 0; }
    .cal-week-table th, .cal-week-table td { border-color: var(--line) !important; vertical-align: top; }
    .cal-week-head { min-width: 155px; text-align: center; background: var(--soft); padding: 8px 6px !important; }
    .cal-week-head.is-today, .cal-week-cell.is-today { background: var(--accent-soft); }
    .cal-week-head a { color: inherit; }
    .cal-week-head a:hover .fw-bold { text-decoration: underline; }
    .cal-week-cell { padding: 6px !important; min-height: 120px; }
    .cal-week-counts { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px; margin-top: 4px; }
    .cal-legend { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
  </style>
@endpush

@section('content')
  @php
    $chipClass = function ($appointment) use ($statusLabels, $statusClasses) {
      $value = $appointment->status instanceof \BackedEnum ? $appointment->status->value : (string) $appointment->status;
      $class = $statusClasses[$value] ?? 'status-neutral';
      if (in_array($value, ['cancelled', 'no_show'], true)) {
        $class .= ' is-muted';
      }
      return $class;
    };
    $chipStatus = function ($appointment) use ($statusLabels) {
      $value = $appointment->status instanceof \BackedEnum ? $appointment->status->value : (string) $appointment->status;
      return $statusLabels[$value] ?? $value;
    };
    $chipPatient = function ($appointment) {
      $name = trim((string) ($appointment->patient->first_name ?? '') . ' ' . (string) ($appointment->patient->last_name ?? ''));
      return $name !== '' ? $name : (string) $appointment->booking_code;
    };
  @endphp

  {{-- Filters --}}
  <form method="GET" action="{{ route('admin.appointments.calendar') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label for="cal-view" class="form-label small text-muted mb-1">بازه نمایش</label>
        <select id="cal-view" name="view" class="form-select">
          <option value="day" @selected($view === 'day')>روزانه</option>
          <option value="week" @selected($view === 'week')>هفتگی</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label for="cal-date-jalali" class="form-label small text-muted mb-1">تاریخ (شمسی)</label>
        <input type="text"
               id="cal-date-jalali"
               value="{{ $dateJalali }}"
               class="form-control"
               data-jalali-picker
               data-target="#cal-date"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱">
        <input type="hidden" id="cal-date" name="date" value="{{ $date->toDateString() }}">
      </div>
      <div class="col-6 col-md-3">
        <label for="cal-branch" class="form-label small text-muted mb-1">شعبه</label>
        <select id="cal-branch" name="clinic_branch_id" class="form-select">
          <option value="">همه شعبه‌ها</option>
          @foreach($branches as $branchOption)
            <option value="{{ $branchOption->id }}" @selected((string) ($branch?->id) === (string) $branchOption->id)>
              {{ $branchOption->name }}@if(! $branchOption->is_active) (غیرفعال)@endif
            </option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label for="cal-group" class="form-label small text-muted mb-1">ستون‌ها بر اساس</label>
        <select id="cal-group" name="group_by" class="form-select">
          <option value="device" @selected($groupBy === 'device')>دستگاه</option>
          <option value="doctor" @selected($groupBy === 'doctor')>پزشک</option>
          <option value="service" @selected($groupBy === 'service')>خدمت</option>
        </select>
      </div>
      <div class="col-12 col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-taban-primary w-100">نمایش</button>
      </div>
    </div>
  </form>

  {{-- Navigation --}}
  <div class="surface-card mb-3 py-2 px-3">
    <div class="cal-toolbar">
      <div class="d-flex flex-wrap align-items-center gap-2">
        <a href="{{ $prevUrl }}" class="btn btn-taban-soft btn-sm py-1 px-2">‹ {{ $prevLabel }}</a>
        <a href="{{ $todayUrl }}" class="btn btn-taban-soft btn-sm py-1 px-2">امروز</a>
        <a href="{{ $nextUrl }}" class="btn btn-taban-soft btn-sm py-1 px-2">{{ $nextLabel }} ›</a>
      </div>
      <div class="cal-toolbar-title">
        @if($view === 'week')
          {{ $weekTitle }}
        @else
          {{ $dayTitle }}
        @endif
        @if($branch)
          <span class="status-pill status-neutral ms-1">{{ $branch->name }}</span>
        @endif
      </div>
      <div class="cal-legend">
        <span class="status-pill status-warn">در انتظار ثبت</span>
        <span class="status-pill status-accent">در انتظار تماس</span>
        <span class="status-pill status-ok">تأیید / تکمیل شده</span>
        <span class="status-pill status-info">پذیرش / در حال انجام</span>
        <span class="status-pill status-danger">لغو شده</span>
      </div>
    </div>
  </div>

  @if($view === 'week')
    {{-- ============ WEEK MODE: Saturday → Friday matrix ============ --}}
    <div class="surface-card p-0 overflow-hidden">
      <div class="cal-scroll">
        <table class="table cal-week-table">
          <thead>
            <tr>
              @foreach($weekDays as $day)
                <th class="cal-week-head {{ $day['is_today'] ? 'is-today' : '' }}">
                  <a href="{{ $day['day_url'] }}" title="نمایش روزانه این روز">
                    <div class="fw-bold">{{ $day['weekday_label'] }}</div>
                    <small class="text-muted">{{ $day['date_label'] }}</small>
                    <small class="text-muted d-block" dir="ltr">{{ $day['date_short'] }}</small>
                  </a>
                  <div class="cal-week-counts">
                    <span class="status-pill status-neutral">{{ $day['count'] }} نوبت</span>
                    @if($day['active_count'] > 0)
                      <span class="status-pill status-ok">{{ $day['active_count'] }} فعال</span>
                    @endif
                  </div>
                </th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            <tr>
              @foreach($weekDays as $day)
                <td class="cal-week-cell {{ $day['is_today'] ? 'is-today' : '' }}">
                  @forelse($day['appointments'] as $appointment)
                    <a href="{{ route('admin.appointments.show', $appointment) }}"
                       class="cal-chip {{ $chipClass($appointment) }}"
                       title="{{ $chipPatient($appointment) }} — {{ $appointment->service->name ?? '' }} ({{ $chipStatus($appointment) }})">
                      <span class="cal-chip-head">
                        <span dir="ltr">{{ $appointment->starts_at?->format('H:i') }}</span>
                        <span>{{ $chipStatus($appointment) }}</span>
                      </span>
                      <span class="cal-chip-name">
                        @if($appointment->is_emergency_slot ?? false)🚨 اورژانسی · @endif{{ $chipPatient($appointment) }}
                      </span>
                      <span class="cal-chip-service">{{ $appointment->service->name ?? '—' }}</span>
                    </a>
                  @empty
                    <div class="text-muted small py-2 text-center">نوبتی ثبت نشده</div>
                  @endforelse

                  @if($canCreate && $day['create_url'])
                    <a href="{{ $day['create_url'] }}" class="cal-free-link mt-1">+ ثبت نوبت این روز</a>
                  @endif
                </td>
              @endforeach
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  @else
    {{-- ============ DAY MODE: slot grid × Device / Doctor / Service ============ --}}
    @if($dayAppointmentsCount === 0)
      <div class="alert alert-light border rounded-4 small mb-3">
        برای این روز نوبتی ثبت نشده است؛ با کلیک روی هر سلول آزاد می‌توانید مستقیم نوبت جدید ثبت کنید.
      </div>
    @endif

    <div class="surface-card p-0 overflow-hidden">
      <div class="cal-scroll">
        <table class="table cal-table">
          <thead>
            <tr>
              <th class="cal-time-col">ساعت</th>
              @foreach($columns as $column)
                <th class="cal-col-head">
                  <span class="fw-bold">{{ $column['title'] }}</span>
                  @if($column['meta'] !== '')
                    <span class="cal-col-meta">{{ $column['meta'] }}</span>
                  @endif
                </th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            @foreach($slots as $slot)
              <tr>
                <th class="cal-time-col">
                  <div dir="ltr">{{ $slot['label'] }}</div>
                  <small class="text-muted d-block" dir="ltr" style="font-size: 10px;">تا {{ $slot['end_label'] }}</small>
                </th>
                @foreach($columns as $column)
                  @php
                    $cell = $cells[$column['key']][$slot['index']] ?? null;
                    $cellBusy = $cell ? (bool) $cell['busy'] : false;
                  @endphp
                  <td class="cal-cell {{ $cellBusy ? 'is-busy' : 'is-free' }}">
                    @if($cell)
                      @if(! $cellBusy)
                        @if($canCreate && $cell['create_url'])
                          <a href="{{ $cell['create_url'] }}"
                             class="cal-free-link"
                             title="ثبت نوبت جدید در {{ $slot['start_time'] }} — {{ $column['title'] }}">+ ثبت نوبت</a>
                        @else
                          <span class="cal-free-label">آزاد</span>
                        @endif
                      @endif

                      @foreach($cell['appointments'] as $appointment)
                        <a href="{{ route('admin.appointments.show', $appointment) }}"
                           class="cal-chip {{ $chipClass($appointment) }}"
                           title="{{ $chipPatient($appointment) }} — {{ $appointment->service->name ?? '' }} ({{ $chipStatus($appointment) }})">
                          <span class="cal-chip-head">
                            <span dir="ltr">{{ $appointment->starts_at?->format('H:i') }}–{{ $appointment->ends_at?->format('H:i') }}</span>
                            <span>{{ $chipStatus($appointment) }}</span>
                          </span>
                          <span class="cal-chip-name">
                            @if($appointment->is_emergency_slot ?? false)🚨 اورژانسی · @endif{{ $chipPatient($appointment) }}
                          </span>
                          <span class="cal-chip-service">{{ $appointment->service->name ?? '—' }}</span>
                        </a>
                      @endforeach
                    @endif
                  </td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    </div>
  @endif
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
