@extends('admin.layouts.master')

@section('title', 'جواب‌ها و پرونده پزشکی')
@section('page_title', 'جواب‌ها و پرونده پزشکی')
@section('page_subtitle', 'آپلود روی دیسک خصوصی، انتشار امن جواب برای بیمار و دانلود با ثبت در لاگ حسابرسی')

@section('page_actions')
  @php
    $staff = auth('staff')->user();
    $canUpload = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('imaging_results.upload');
  @endphp
  @if($canUpload)
    <a href="{{ route('admin.medical-records.create') }}" class="btn btn-taban-primary">+ ثبت جواب جدید</a>
  @endif
@endsection

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };
  @endphp

  {{-- Filters --}}
  <form method="GET" action="{{ route('admin.medical-records.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-5">
        <label class="form-label small text-muted mb-1" for="mr-q">جستجو</label>
        <input type="text"
               id="mr-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="عنوان جواب، نام بیمار، موبایل، کد ملی یا کد نوبت">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="mr-status">وضعیت انتشار</label>
        <select id="mr-status" name="status" class="form-select">
          <option value="">همه</option>
          <option value="published" @selected($status === 'published')>منتشر شده</option>
          <option value="unpublished" @selected($status === 'unpublished')>منتشر نشده</option>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small text-muted mb-1" for="mr-type">نوع پرونده</label>
        <select id="mr-type" name="record_type" class="form-select">
          <option value="">همه</option>
          @foreach($recordTypes as $value => $label)
            <option value="{{ $value }}" @selected($recordType === $value)>{{ $label }}</option>
          @endforeach
        </select>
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
            <th>عنوان</th>
            <th>بیمار</th>
            <th>نوع</th>
            <th>نوبت</th>
            <th>فایل‌ها</th>
            <th>تاریخ ثبت</th>
            <th>انتشار</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($records as $record)
            @php
              $patient = $record->patient;
            @endphp
            <tr>
              <td>
                <div class="fw-semibold">{{ $record->title }}</div>
                <small class="text-muted">ثبت توسط: {{ $record->staff_user->name ?? '—' }}</small>
              </td>
              <td>
                <div>{{ $patient->first_name ?? '—' }} {{ $patient->last_name ?? '' }}</div>
                <small class="text-muted" dir="ltr">{{ $patient->phone ?? '' }}</small>
              </td>
              <td>{{ $recordTypes[$record->record_type] ?? $record->record_type }}</td>
              <td>
                @if($record->appointment)
                  <span dir="ltr">{{ $record->appointment->booking_code }}</span>
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td>
                <span class="status-pill status-neutral">{{ $record->medical_record_files_count }} فایل</span>
              </td>
              <td>
                <div>{{ $formatDate($record->recorded_at ?? $record->created_at, 'Y/m/d') }}</div>
                <small class="text-muted">{{ $formatDate($record->created_at, 'H:i') }}</small>
              </td>
              <td>
                @if($record->published_at)
                  <span class="status-pill status-ok">منتشر شده</span>
                @else
                  <span class="status-pill status-warn">منتشر نشده</span>
                @endif
              </td>
              <td class="text-end text-nowrap">
                <a href="{{ route('admin.medical-records.show', $record) }}" class="btn btn-taban-soft btn-sm py-1 px-2">مشاهده و فایل‌ها</a>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="8" class="text-center text-muted py-5">
                پرونده یا جوابی با این فیلتر پیدا نشد.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($records, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $records->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
