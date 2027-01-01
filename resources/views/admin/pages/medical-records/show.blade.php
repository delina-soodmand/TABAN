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

    $downloadExpiryDays = $downloadExpiryDays ?? \App\Support\ClinicSettings::recordDownloadExpiryDays();
    $expiresAt = $record->download_expires_at;
    $isExpired = $expiresAt !== null && $expiresAt->isPast();
    $remainingDays = 0;
    if ($expiresAt !== null && ! $isExpired) {
      $remainingDays = max(1, (int) ceil(abs(now()->diffInSeconds($expiresAt)) / 86400));
    }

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
      'image' => 'تصویر',
      'report' => 'گزارش',
      'other' => 'سایر',
      'document' => 'سند (PDF)',
      'dicom' => 'DICOM',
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
          @if($record->images_ready_at)
            <span class="status-pill status-ok">مرحله ۱: تصاویر آماده</span>
          @endif
          @if($record->report_ready_at)
            <span class="status-pill status-ok">مرحله ۲: گزارش آماده</span>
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

          {{-- Two-stage workflow + 7-day download window --}}
          <div class="col-6">
            <div class="text-muted small mb-1">مرحله ۱ — آمادگی تصاویر</div>
            <div>
              @if($record->images_ready_at)
                <span class="status-pill status-ok">{{ $formatDate($record->images_ready_at, 'Y/m/d H:i') }}</span>
              @else
                <span class="text-muted small">ثبت نشده</span>
              @endif
            </div>
          </div>
          <div class="col-6">
            <div class="text-muted small mb-1">مرحله ۲ — آمادگی گزارش</div>
            <div>
              @if($record->report_ready_at)
                <span class="status-pill status-ok">{{ $formatDate($record->report_ready_at, 'Y/m/d H:i') }}</span>
              @else
                <span class="text-muted small">ثبت نشده</span>
              @endif
            </div>
          </div>
          <div class="col-12">
            <div class="text-muted small mb-1">مهلت دانلود بیمار ({{ \App\Support\PersianDigits::toPersian((string) $downloadExpiryDays) }} روزه)</div>
            @if($expiresAt !== null)
              @if($isExpired)
                <span class="status-pill status-danger">منقضی شده در {{ $formatDate($expiresAt, 'Y/m/d H:i') }}</span>
                <div class="text-muted small mt-1">مهلت دانلود بیمار به پایان رسیده؛ با دکمهٔ «تمدید مهلت دانلود» می‌توانید دوباره فعال کنید.</div>
              @else
                <span class="status-pill status-ok">تا {{ $formatDate($expiresAt, 'Y/m/d H:i') }} — {{ \App\Support\PersianDigits::toPersian((string) $remainingDays) }} روز باقی‌مانده</span>
              @endif
            @else
              <span class="text-muted small">هنوز تعیین نشده؛ با انتشار یا ثبت هر مرحله، خودکار تنظیم می‌شود.</span>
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

      {{-- Two-stage workflow (images → report) + download expiry controls --}}
      @if($canUpload || $canPublish)
        <div class="surface-card mb-3">
          <div class="surface-card-header">
            <h2 class="surface-card-title">گردش کار دو مرحله‌ای جواب و مهلت دانلود</h2>
          </div>

          <p class="text-muted small mb-3">
            کلینیک جواب را در دو مرحله به بیمار اطلاع می‌دهد: مرحله ۱ «آمادگی تصاویر» و مرحله ۲ «آمادگی گزارش».
            مرحله ۱ فقط فایل‌های تصویری را منتشر می‌کند و فایل‌های گزارش/سایر تا مرحله ۲ پیش‌نویس و از دید بیمار پنهان می‌مانند.
            با ثبت هر مرحله، اگر فایلی منتشر شود جواب برای بیمار قابل مشاهده می‌شود و مهلت دانلود
            {{ \App\Support\PersianDigits::toPersian((string) $downloadExpiryDays) }} روزهٔ آن (در صورت تنظیم‌نبودن) آغاز می‌شود.
          </p>

          <div class="d-flex flex-wrap gap-2 mb-3">
            @if($canUpload || $canPublish)
              <form method="POST" action="{{ route('admin.medical-records.images-ready', $record) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="btn btn-taban-soft btn-sm" @if($record->images_ready_at) disabled @endif>
                  @if($record->images_ready_at) ✓ @endif مرحله ۱: آمادگی تصاویر
                </button>
              </form>

              <form method="POST" action="{{ route('admin.medical-records.report-ready', $record) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="btn btn-taban-soft btn-sm" @if($record->report_ready_at) disabled @endif>
                  @if($record->report_ready_at) ✓ @endif مرحله ۲: آمادگی گزارش
                </button>
              </form>
            @endif

            @if($canPublish)
              <form method="POST" action="{{ route('admin.medical-records.extend-download', $record) }}" class="d-flex gap-2 align-items-center">
                @csrf
                @method('PATCH')
                <input type="number" name="extra_days" min="1" max="90" value="{{ (int) $downloadExpiryDays }}" class="form-control form-control-sm" style="width: 88px;" aria-label="تعداد روز تمدید">
                <button type="submit" class="btn btn-taban-soft btn-sm">تمدید مهلت دانلود</button>
              </form>
            @endif
          </div>
        </div>
      @endif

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
            <label for="extra-category" class="form-label small text-muted mb-1">دستهٔ فایل (اختیاری)</label>
            <select id="extra-category" name="file_category" class="form-select mb-2">
              <option value="">تشخیص خودکار از نوع فایل</option>
              <option value="image">تصویر (مرحله ۱)</option>
              <option value="report">گزارش (مرحله ۲)</option>
              <option value="other">سایر (مرحله ۲)</option>
            </select>
            <div class="text-muted mb-3" style="font-size: 11.5px;">
              پسوندهای مجاز: {{ implode(', ', $allowedExtensions) }} — حجم هر فایل حداکثر {{ (int) round($maxKilobytes / 1024) }} مگابایت.
              فایل‌های جدید ابتدا «پیش‌نویس» هستند و فقط با ثبت مرحلهٔ مربوطه برای بیمار منتشر می‌شوند.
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
                  <td>
                    {{ $categoryLabels[$file->file_category] ?? $file->file_category }}
                    @if($file->isPublished())
                      <span class="status-pill status-ok">منتشرشده</span>
                    @else
                      <span class="status-pill">پیش‌نویس (پنهان از بیمار)</span>
                    @endif
                  </td>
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
