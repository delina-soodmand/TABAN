@extends('admin.layouts.master')

@section('title', 'پیام‌های تماس')
@section('page_title', 'پیام‌های تماس')
@section('page_subtitle', 'پیام‌های فرم تماس سایت عمومی (contact_messages) — علامت‌گذاری خوانده‌شده، پاسخ‌داده‌شده و بایگانی')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $statusClasses = [
      'new' => 'status-accent',
      'read' => 'status-info',
      'replied' => 'status-ok',
      'archived' => 'status-neutral',
    ];
  @endphp

  <div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="پیام‌های جدید" :value="$counts['new'] ?? 0" meta="هنوز بررسی نشده" accent />
    </div>
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="خوانده شده" :value="$counts['read'] ?? 0" meta="در حال پیگیری" />
    </div>
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="پاسخ داده شده" :value="$counts['replied'] ?? 0" meta="پاسخ ثبت شده" />
    </div>
    <div class="col-6 col-xl-3">
      <x-admin.kpi-card label="بایگانی شده" :value="$counts['archived'] ?? 0" meta="بسته شده" />
    </div>
  </div>

  <div class="filter-pills mb-3">
    <a href="{{ route('admin.contact-messages.index') }}" class="filter-pill {{ $status === '' ? 'active' : '' }}">همه</a>
    @foreach($statusLabels as $value => $label)
      <a href="{{ route('admin.contact-messages.index', ['status' => $value]) }}"
         class="filter-pill {{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  <form method="GET" action="{{ route('admin.contact-messages.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="cm-q" class="form-label small text-muted mb-1">جستجو</label>
        <input type="text" id="cm-q" name="q" value="{{ $search }}" class="form-control" placeholder="نام، تلفن، ایمیل، موضوع یا متن پیام">
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
      </div>
    </div>
  </form>

  @forelse($messages as $inboxMessage)
    <div class="surface-card mb-3">
      <div class="surface-card-header">
        <div>
          <h2 class="surface-card-title">{{ $inboxMessage->subject ?: 'بدون موضوع' }}</h2>
          <div class="text-muted small">
            فرستنده: <span class="fw-semibold">{{ $inboxMessage->name }}</span>
            @if($inboxMessage->phone)
              — <span dir="ltr">{{ $inboxMessage->phone }}</span>
            @endif
            @if($inboxMessage->email)
              — <span dir="ltr">{{ $inboxMessage->email }}</span>
            @endif
            — {{ $formatDate($inboxMessage->created_at) }}
            @if($inboxMessage->clinic_branch)
              — شعبه: {{ $inboxMessage->clinic_branch->name }}
            @endif
          </div>
        </div>
        <span class="status-pill {{ $statusClasses[$inboxMessage->status] ?? 'status-neutral' }}">
          {{ $statusLabels[$inboxMessage->status] ?? $inboxMessage->status }}
        </span>
      </div>

      <div class="mb-3" style="white-space: pre-line;">{{ $inboxMessage->message }}</div>

      @if($inboxMessage->staff_note || $inboxMessage->handled_by_staff_user || $inboxMessage->replied_at)
        <div class="border-top pt-2 mb-3 text-muted small">
          @if($inboxMessage->handled_by_staff_user)
            <div>پیگیری توسط: {{ $inboxMessage->handled_by_staff_user->name }}</div>
          @endif
          @if($inboxMessage->replied_at)
            <div>زمان پاسخ: {{ $formatDate($inboxMessage->replied_at) }}</div>
          @endif
          @if($inboxMessage->staff_note)
            <div>یادداشت پرسنل: {{ $inboxMessage->staff_note }}</div>
          @endif
        </div>
      @endif

      <form method="POST" action="{{ route('admin.contact-messages.status', $inboxMessage) }}" class="border-top pt-3">
        @csrf
        @method('PATCH')

        <div class="row g-2 align-items-end">
          <div class="col-12 col-md-3">
            <label for="cm-status-{{ $inboxMessage->id }}" class="form-label small text-muted mb-1">تغییر وضعیت</label>
            <select id="cm-status-{{ $inboxMessage->id }}" name="status" class="form-select" required>
              <option value="read" @selected($inboxMessage->status === 'read')>خوانده شده</option>
              <option value="replied" @selected($inboxMessage->status === 'replied')>پاسخ داده شده</option>
              <option value="archived" @selected($inboxMessage->status === 'archived')>بایگانی شده</option>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label for="cm-note-{{ $inboxMessage->id }}" class="form-label small text-muted mb-1">یادداشت پرسنل (اختیاری)</label>
            <input type="text"
                   id="cm-note-{{ $inboxMessage->id }}"
                   name="staff_note"
                   value="{{ $inboxMessage->staff_note }}"
                   class="form-control"
                   maxlength="2000"
                   placeholder="نتیجهٔ پیگیری تلفنی یا یادداشت برای همکاران">
          </div>
          <div class="col-12 col-md-3">
            <button type="submit" class="btn btn-taban-primary w-100">ذخیره وضعیت</button>
          </div>
        </div>
      </form>
    </div>
  @empty
    <div class="surface-card text-center text-muted py-5">
      پیامی با این فیلتر پیدا نشد.
    </div>
  @endforelse

  @if(method_exists($messages, 'links'))
    <div class="d-flex justify-content-center">
      {{ $messages->withQueryString()->links() }}
    </div>
  @endif
@endsection
