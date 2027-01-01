@extends('patient.layouts.master')

@section('title', 'جواب‌های تصویربرداری')
@section('page_title', 'جواب‌های تصویربرداری')
@section('page_subtitle', 'فقط گزارش‌های تأیید و منتشرشده توسط پزشک در این بخش نمایش داده می‌شود')

@section('page_actions')
  <a href="{{ Route::has('patient.appointments.create') ? route('patient.appointments.create') : '#' }}"
     class="btn-p btn-p-sm btn-p-accent">＋ رزرو نوبت جدید</a>
@endsection

@php
  $downloadExpiryDays = $downloadExpiryDays ?? \App\Support\ClinicSettings::recordDownloadExpiryDays();
  $clinicPhone = $clinicPhone ?? \App\Support\ClinicSettings::clinicPhonePersian();
  $clinicPhoneTel = $clinicPhoneTel ?? \App\Support\ClinicSettings::clinicPhoneTel();
  // ---------------------------------------------------------------------
  // Placeholder data — replace with: $records
  // Only records with medical_records.is_visible_to_patient = true AND
  // published_at != null must ever be sent to this view.
  // NOTE: 'status' here is a local presentation key only ('published' when
  // is_visible_to_patient && published_at, otherwise 'pending'); it is NOT
  // an app/Enums case. Do not pass it to x-patient.status-badge.
  // ---------------------------------------------------------------------
  $records = $records ?? [
    (object) [
      'id' => 501,
      'title' => 'ام‌آر‌آی زانو راست',
      'record_type_label' => 'گزارش تصویربرداری',
      'recorded_at_label' => '۲۸ آذر ۱۴۰۵',
      'doctor_name' => 'دکتر سارا محمدی',
      'appointment_code' => 'TB-1405-071',
      'status' => 'published',
      'summary' => 'نتیجه: پارگی نسبی رباط صلیبی خلفی مشاهده نمی‌شود. مایع مختصر در فضای مفصل زانو. ساختار استخوانی و غضروف‌ها سالم گزارش شده است. توصیه شده است تفسیر گزارش توسط پزشک معالج انجام شود.',
      'files' => [
        (object) ['id' => 701, 'name' => 'گزارش-ام‌آر‌آی-زانو-راست.pdf', 'size_label' => '۴۲۰ کیلوبایت', 'category' => 'report', 'icon' => '📄'],
        (object) ['id' => 702, 'name' => 'تصاویر-DICOM-زانو-راست.zip', 'size_label' => '۸۶ مگابایت', 'category' => 'dicom', 'icon' => '🗜️'],
      ],
    ],
    (object) [
      'id' => 488,
      'title' => 'سی‌تی‌اسکن سینوس‌ها',
      'record_type_label' => 'گزارش تصویربرداری',
      'recorded_at_label' => '۳۰ آذر ۱۴۰۵',
      'doctor_name' => 'تیم پزشکی تابان',
      'appointment_code' => 'TB-1405-077',
      'status' => 'pending',
      'summary' => null,
      'files' => [],
    ],
    (object) [
      'id' => 402,
      'title' => 'سونوگرافی شکم و لگن',
      'record_type_label' => 'گزارش تصویربرداری',
      'recorded_at_label' => '۱۲ آبان ۱۴۰۵',
      'doctor_name' => 'دکتر نگار کریمی',
      'appointment_code' => 'TB-1405-044',
      'status' => 'published',
      'summary' => 'کبد، طحال، کیسه صفرا و کلیه‌ها در محدوده طبیعی گزارش شد. یافته غیرطبیعی قابل توجهی مشاهده نشد.',
      'files' => [
        (object) ['id' => 611, 'name' => 'گزارش-سونوگرافی-شکم.pdf', 'size_label' => '۳۱۰ کیلوبایت', 'category' => 'report', 'icon' => '📄'],
      ],
    ],
  ];
@endphp

@section('content')
  <div class="callout callout-info mb-3" role="note">
    <span class="callout-icon" aria-hidden="true">🔒</span>
    <div>
      <div class="callout-title">پرونده تصویربرداری شما، محرمانه و امن است</div>
      گزارش‌ها فقط پس از تأیید و انتشار پزشک نمایش داده می‌شوند. دانلود فایل‌ها از طریق <strong>لینک امضاشده و موقت (Signed URL)</strong> است که
      پس از ۱۵ دقیقه منقضی می‌شود و هر دانلود در لاگ حسابرسی ثبت می‌گردد. مهلت دانلود هر جواب <strong>{{ \App\Support\PersianDigits::toPersian((string) $downloadExpiryDays) }} روز</strong> پس از انتشار است
      و ورود به این بخش تنها با رمز یک‌بارمصرف پیامکی (OTP) انجام می‌شود. گزارش تصویربرداری جایگزین ویزیت پزشک نیست.
    </div>
  </div>

  {{-- Filter chips --}}
  <div class="filter-chips" data-filter-group="records" role="group" aria-label="فیلتر جواب‌ها">
    <button type="button" class="filter-chip is-active" data-filter-chip="records" data-filter-value="all" aria-pressed="true">همه</button>
    <button type="button" class="filter-chip" data-filter-chip="records" data-filter-value="published" aria-pressed="false">آماده دریافت</button>
    <button type="button" class="filter-chip" data-filter-chip="records" data-filter-value="pending" aria-pressed="false">در انتظار گزارش</button>
  </div>

  <div class="stack" data-filter-container="records">
    @forelse($records as $record)
      @php $rStatus = $record->status instanceof \BackedEnum ? $record->status->value : (string) $record->status; @endphp

      @if($rStatus === 'published')
        <article class="record-card" data-filter-item="published" aria-label="گزارش {{ $record->title }}">
          <div class="record-head">
            <div>
              <h2 class="record-title">{{ $record->title }}</h2>
              <div class="record-meta">
                {{ $record->record_type_label }} · تاریخ انتشار: {{ $record->recorded_at_label }}
                @if(!empty($record->doctor_name)) · پزشک: {{ $record->doctor_name }} @endif
                @if(!empty($record->appointment_code)) · کد نوبت: <span dir="ltr">{{ $record->appointment_code }}</span> @endif
              </div>
            </div>
            <div class="d-flex align-items-center gap-1 flex-wrap">
              @if(!empty($record->images_ready))
                <span class="status-pill status-ok">مرحله ۱: تصاویر آماده</span>
              @endif
              @if(!empty($record->report_ready))
                <span class="status-pill status-ok">مرحله ۲: گزارش آماده</span>
              @endif
              <span class="status-pill status-ok">منتشر شده</span>
            </div>
          </div>

          @if(!empty($record->images_ready_at_label) || !empty($record->report_ready_at_label))
            <div class="record-meta mb-2">
              @if(!empty($record->images_ready_at_label))
                <span>🖼️ آمادگی تصاویر (مرحله ۱): {{ $record->images_ready_at_label }}</span>
              @endif
              @if(!empty($record->report_ready_at_label))
                <span> · 📝 آمادگی گزارش (مرحله ۲): {{ $record->report_ready_at_label }}</span>
              @endif
            </div>
          @endif

          @if(!empty($record->download_expires_at_label))
            @if($record->is_expired ?? false)
              <div class="callout callout-warn">
                <span class="callout-icon" aria-hidden="true">⌛</span>
                <div>
                  <div class="callout-title">مهلت دانلود به پایان رسیده است</div>
                  مهلت {{ \App\Support\PersianDigits::toPersian((string) $downloadExpiryDays) }} روزهٔ دانلود این جواب در {{ $record->download_expires_at_label }} به پایان رسیده است؛ برای دریافت مجدد با پذیرش کلینیک به شماره
                  <a href="tel:{{ $clinicPhoneTel }}" dir="ltr">{{ $clinicPhone }}</a> تماس بگیرید.
                </div>
              </div>
            @else
              <div class="signed-note">
                <span aria-hidden="true">⏳</span>
                <span>مهلت دانلود این جواب تا {{ $record->download_expires_at_label }} است ({{ \App\Support\PersianDigits::toPersian((string) ($record->remaining_days ?? 0)) }} روز دیگر).</span>
              </div>
            @endif
          @endif

          @if(!empty($record->summary))
            <details class="record-more">
              <summary>مشاهده خلاصه گزارش</summary>
              <div class="record-content-text">{{ $record->summary }}</div>
            </details>
          @endif

          @if(!empty($record->files))
            <div class="record-files">
              @foreach($record->files as $file)
                @php
                  $downloadUrl = '#';
                  if (Route::has('patient.records.download')) {
                      $downloadUrl = URL::temporarySignedRoute(
                          'patient.records.download',
                          now()->addMinutes(15),
                          ['record' => $record->id, 'file' => $file->id]
                      );
                  }
                @endphp
                <div class="record-file">
                  <div class="record-file-info">
                    <span class="file-badge" aria-hidden="true">{{ $file->icon ?? '📄' }}</span>
                    <span>
                      <span class="file-name">{{ $file->name }}</span>
                      <span class="file-size">{{ $file->size_label }}</span>
                    </span>
                  </div>
                  @if($record->is_expired ?? false)
                    <span class="btn-p btn-p-sm btn-p-soft" aria-disabled="true">مهلت دانلود تمام شده</span>
                  @else
                    <a href="{{ $downloadUrl }}"
                       class="btn-p btn-p-sm btn-p-primary"
                       @if($downloadUrl === '#') data-download-placeholder aria-disabled="true" @endif
                       rel="nofollow">
                      ⬇️ دانلود
                    </a>
                  @endif
                </div>
              @endforeach
            </div>
            <div class="signed-note">
              <span aria-hidden="true">🛡️</span>
              <span>لینک دانلود امن است و پس از ۱۵ دقیقه منقضی می‌شود. در صورت انقضا، صفحه را دوباره باز کنید.</span>
            </div>
          @else
            <div class="small text-muted mt-2">فایلی برای این گزارش ثبت نشده است.</div>
          @endif
        </article>
      @else
        <article class="record-card is-pending" data-filter-item="pending" aria-label="گزارش در انتظار {{ $record->title }}">
          <div class="record-head">
            <div>
              <h2 class="record-title">{{ $record->title }}</h2>
              <div class="record-meta">
                اسکن انجام‌شده در {{ $record->recorded_at_label }}
                @if(!empty($record->appointment_code)) · کد نوبت: <span dir="ltr">{{ $record->appointment_code }}</span> @endif
              </div>
            </div>
            <span class="status-pill status-warn">در انتظار گزارش</span>
          </div>

          <div class="callout callout-warn">
            <span class="callout-icon" aria-hidden="true">✍️</span>
            <div>
              <div class="callout-title">گزارش شما در حال نگارش توسط پزشک است</div>
              معمولاً تا ۲۴ ساعت کاری پس از اسکن آماده می‌شود. به محض انتشار گزارش، پیامک اطلاع‌رسانی برای شما ارسال می‌شود و
              همین‌جا قابل مشاهده و دانلود خواهد بود. تا آن زمان نیازی به تماس با پذیرش نیست.
            </div>
          </div>
        </article>
      @endif
    @empty
      <div class="empty-state">
        <div class="empty-state-icon" aria-hidden="true">🩻</div>
        <div class="fw-bold mb-2">هنوز جوابی برای نمایش ندارید</div>
        <div>پس از انجام اسکن و انتشار گزارش توسط پزشک، جواب شما در همین صفحه قرار می‌گیرد.</div>
      </div>
    @endforelse
  </div>

  <div class="empty-state" data-filter-empty hidden>
    <div class="empty-state-icon" aria-hidden="true">🔎</div>
    موردی با این فیلتر پیدا نشد.
  </div>
@endsection
