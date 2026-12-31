@extends('admin.layouts.master')

@section('title', 'جواب: ' . $record->title)
@section('page_title', $record->title)
@section('page_subtitle', 'پرونده پزشکی شماره ' . $record->id)

@section('page_actions')
  <a href="{{ route('admin.medical-records.index') }}" class="btn btn-taban-soft">بازگشت به فهرست جواب‌ها</a>
  @if($record->patient)
    <a href="{{ route('admin.patients.show', $record->patient) }}" class="btn btn-taban-soft">پروندهٔ بیمار</a>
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

    $formatSize = function ($bytes) {
      $bytes = (int) $bytes;

      if ($bytes <= 0) {
        return '—';
      }

      if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' مگابایت';
      }

      return number_format((int) round($bytes / 1024)) . ' کیلوبایت';
    };

    $categoryLabels = [
      'document' => 'سند (PDF)',
      'image' => 'تصویر',
      'dicom' => 'DICOM',
      'report' => 'گزارش',
    ];
  @endphp

  <div class="row g-3">
    <div class="col-12 col-xl-4">
      <div class="surface-card mb-3">
        <div class="surface-card-header">
          <h2 class="surface-card-title">مشخصات جواب</h2>
          @if($record->published_at)
            <span class="status-pill status-ok">منتشر شده</span>
          @else
            <span class="status-pill status-warn">منتشر نشده</span>
          @endif
        </div>

        <div class="row g-3">
          <div class="col-12">
            <div class="text-muted small mb-1">بیمار</div>
            @if($record->patient)
              <div class="fw-bold">{{ $record->patient->first_name }} {{ $record->patient->last_name }}</div>
              <div class="text-muted small" dir="ltr">{{ $record->patient->phone }}</div>
            @else
              <div class="text-muted">—</div>
            @endif
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">نوع پرونده</div>
            <div>{{ $recordTypes[$record->record_type] ?? $record->record_type }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">تاریخ ثبت</div>
            <div>{{ $formatDate($record->recorded_at ?? $record->created_at, 'Y/m/d') }}</div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">نوبت مرتبط</div>
            <div>
              @if($record->appointment)
                <a href="{{ route('admin.appointments.show', $record->appointment) }}" dir="ltr">{{ $record->appointment->booking_code }}</a>
              @else
                <span class="text-muted">—</span>
              @endif
            </div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">ثبت توسط</div>
            <div>{{ $record->staff_user->name ?? '—' }}</div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">وضعیت انتشار برای بیمار</div>
            @if($record->published_at)
              <div>
                منتشر شده در {{ $formatDate($record->published_at, 'Y/m/d H:i') }}
                @if($record->published_by_staff_user)
                  توسط {{ $record->published_by_staff_user->name }}
                @endif
              </div>
            @else
              <div class="text-muted small">هنوز منتشر نشده و بیمار آن را نمی‌بیند.</div>
            @endif
          </div>
        </div>

        @if($record->content)
          <div class="border-top mt-3 pt-3">
            <div class="text-muted small mb-1">متن گزارش</div>
            <div style="white-space: pre-line;">{{ $record->content }}</div>
          </div>
        @endif
      </div>

      {{-- Publish / unpublish --}}
      @if($canPublish)
        <div class="surface-card mb-3">
          <div class="surface-card-header">
            <h2 class="surface-card-title">انتشار جواب</h2>
          </div>

          @if($record->published_at)
            <p class="text-muted small mb-3">
              این جواب برای بیمار قابل مشاهده است. با لغو انتشار، از دید بیمار خارج می‌شود.
            </p>
            <form method="POST" action="{{ route('admin.medical-records.unpublish', $record) }}">
              @csrf
              @method('PATCH')
              <button type="submit" class="btn btn-outline-danger w-100 rounded-pill">لغو انتشار جواب</button>
            </form>
          @else
            <p class="text-muted small mb-3">
              با انتشار این جواب، بیمار می‌تواند آن را در پنل خود ببیند. این عمل در لاگ حسابرسی ثبت می‌شود.
            </p>
            <form method="POST" action="{{ route('admin.medical-records.publish', $record) }}">
              @csrf
              @method('PATCH')
              <button type="submit" class="btn btn-taban-primary w-100">انتشار جواب برای بیمار</button>
            </form>
          @endif
        </div>
      @endif

      {{-- Append files --}}
      @if($canUpload)
        <div class="surface-card">
          <div class="surface-card-header">
            <h2 class="surface-card-title">افزودن فایل به این پرونده</h2>
          </div>

          <form method="POST" action="{{ route('admin.medical-records.files.store', $record) }}" enctype="multipart/form-data">
            @csrf
            <label for="extra-files" class="form-label small text-muted mb-1">فایل‌های جدید</label>
            <input type="file"
                   id="extra-files"
                   name="files[]"
                   class="form-control mb-2"
                   multiple
                   accept=".pdf,.jpg,.jpeg,.png,.webp,.dcm"
                   required>
            <div class="text-muted mb-3" style="font-size: 11.5px;">
              پسوندهای مجاز: {{ implode(', ', $allowedExtensions) }} — حجم هر فایل حداکثر {{ (int) round($maxKilobytes / 1024) }} مگابایت.
            </div>
            <button type="submit" class="btn btn-taban-soft w-100">آپلود و افزودن فایل‌ها</button>
          </form>
        </div>
      @endif
    </div>

    <div class="col-12 col-xl-8">
      <div class="surface-card p-0 overflow-hidden">
        <div class="surface-card-header px-3 pt-3">
          <h2 class="surface-card-title">فایل‌های جواب ({{ $record->medical_record_files->count() }})</h2>
        </div>

        <div class="table-responsive">
          <table class="table taban-table">
            <thead>
              <tr>
                <th>نام فایل</th>
                <th>دسته</th>
                <th>نوع MIME</th>
                <th>حجم</th>
                <th>آپلود</th>
                <th class="text-end">دانلود</th>
              </tr>
            </thead>
            <tbody>
              @forelse($record->medical_record_files as $file)
                <tr>
                  <td>
                    <div class="fw-semibold" dir="ltr">{{ $file->original_name }}</div>
                    <small class="text-muted" dir="ltr">{{ $file->file_path }}</small>
                  </td>
                  <td>{{ $categoryLabels[$file->file_category] ?? $file->file_category }}</td>
                  <td dir="ltr"><small>{{ $file->mime_type ?: '—' }}</small></td>
                  <td>{{ $formatSize($file->file_size) }}</td>
                  <td>
                    <div class="small">{{ $file->staff_user->name ?? '—' }}</div>
                    <small class="text-muted">{{ $formatDate($file->created_at, 'Y/m/d H:i') }}</small>
                  </td>
                  <td class="text-end">
                    <a href="{{ route('admin.medical-records.files.download', $file) }}" class="btn btn-taban-soft btn-sm py-1 px-2">
                      دانلود امن
                    </a>
                  </td>
                </tr>
              @empty
                <tr data-empty-row>
                  <td colspan="6" class="text-center text-muted py-4">
                    هنوز فایلی به این پرونده پیوست نشده است.
                  </td>
                </tr>
              @endforelse
            </tbody>
          </table>
        </div>

        <div class="p-3 border-top text-muted small">
          فایل‌ها روی دیسک خصوصی (<span dir="ltr">storage/app/private</span>) ذخیره شده‌اند و فقط از همین مسیر
          با کنترل دسترسی و ثبت در لاگ حسابرسی دانلود می‌شوند. هر دانلود یک ردیف در جدول
          <span dir="ltr">audit_logs</span> ثبت می‌کند.
        </div>
      </div>
    </div>
  </div>
@endsection
