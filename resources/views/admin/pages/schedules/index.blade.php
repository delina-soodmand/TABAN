@extends('admin.layouts.master')

@section('title', 'ساعات کاری و استثناها')
@section('page_title', 'ساعات کاری و استثناها')
@section('page_subtitle', 'برنامهٔ هفتگی (working_hours) و روزهای تعطیل/ساعات اضافه/بلاک (schedule_exceptions) — افزودن، فعال/غیرفعال‌کردن و حذف')

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@section('content')
  @php
    $formatTime = function ($value) {
      if (! $value) {
        return '—';
      }

      if ($value instanceof \DateTimeInterface) {
        return $value->format('H:i');
      }

      return substr((string) $value, 0, 5);
    };

    $formatJalaliDate = function ($value, string $format = 'Y/m/d') {
      if (! $value) {
        return '—';
      }

      return \App\Support\JalaliDate::label($value, $format);
    };

    $oldExceptionBranch = (string) old('clinic_branch_id', $branchId ?? '');
  @endphp

  {{-- ===================== Branch filter ===================== --}}
  <form method="GET" action="{{ route('admin.schedules.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-6">
        <label for="schedules-branch" class="form-label small text-muted mb-1">شعبه</label>
        <select id="schedules-branch" name="branch_id" class="form-select">
          <option value="">همه شعبه‌ها</option>
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}" @selected((int) $branchId === (int) $branch->id)>{{ $branch->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال فیلتر</button>
      </div>
      <div class="col-12 col-md-3 text-muted small">
        فیلتر شعبه بعد از ثبت/حذف هم حفظ می‌شود.
      </div>
    </div>
  </form>

  {{-- ===================== Read-only reference card ===================== --}}
  <div class="surface-card mb-3">
    <div class="surface-card-header">
      <h2 class="surface-card-title">این ردیف‌ها چطور به اسلات‌های نوبت تبدیل می‌شوند؟</h2>
      <span class="status-pill status-info">راهنمای خواندنی — موتور نوبت‌دهی بیمار</span>
    </div>

    <div class="small" style="line-height: 2;">
      <ol class="mb-2 pe-3">
        <li>
          <strong>بازه‌های هفتگی فعال:</strong> موتور نوبت‌دهی (<span dir="ltr">SlotAvailability</span>) برای هر روز فقط ردیف‌های
          <span dir="ltr">working_hours</span> با <span dir="ltr">is_active = true</span> و همان
          <span dir="ltr">weekday</span> (۰ = یکشنبه … ۶ = شنبه) را برمی‌دارد که شعبه‌شان خالی (همهٔ شعبه‌ها) یا همان شعبه باشد و
          خدمتشان خالی یا همان خدمت باشد. اگر برای آن خدمت ردیف اختصاصی وجود داشته باشد همان‌ها ملاک‌اند، وگرنه ردیف‌های عمومیِ شعبه.
          ردیف‌های <strong>غیرفعال</strong> در دیتابیس می‌مانند ولی هیچ اسلاتی تولید نمی‌کنند.
        </li>
        <li>
          <strong>گام اسلات:</strong> فاصلهٔ شروع دو اسلات متوالی از
          <span dir="ltr">BOOKING_SLOT_STEP_MINUTES</span> می‌آید (مقدار فعلی: {{ $bookingSlotStepMinutes }} دقیقه؛ حداقل ۱۰).
          هر اسلات فقط وقتی ساخته می‌شود که «ساعت شروع + مدت خدمت» از پایان بازه بیشتر نباشد.
        </li>
        <li>
          <strong>مدت خدمت و حاشیه‌های ایمنی:</strong> طول هر اسلات از
          <span dir="ltr">services.duration_minutes</span> می‌آید و
          <span dir="ltr">buffer_before_minutes</span> / <span dir="ltr">buffer_after_minutes</span>
          هنگام بررسی تداخل با نوبت‌های فعال، بازهٔ نوبت را از دو طرف بزرگ‌تر می‌کنند.
        </li>
        <li>
          <strong>مهلت رزرو:</strong> اسلات‌هایی که شروعشان زودتر از «الان + <span dir="ltr">services.booking_lead_time_minutes</span>»
          باشد به بیمار پیشنهاد نمی‌شوند.
        </li>
        <li>
          <strong>افق نمایش:</strong> ویزارد بیمار {{ $bookingHorizonDays }} روز آینده را نشان می‌دهد
          (<span dir="ltr">BOOKING_HORIZON_DAYS</span>، بین ۱ تا ۱۴ روز).
        </li>
        <li>
          <strong>حالت جایگزین (fallback) وقتی ردیفی نیست:</strong> اگر برای آن روز هیچ بازهٔ فعالی پیدا نشود و
          <span dir="ltr">BOOKING_DEFAULT_HOURS_FALLBACK</span> روشن باشد، تقویم خالی نمی‌ماند و از بازهٔ پیش‌فرض
          <span dir="ltr">{{ $bookingDefaultStart }} — {{ $bookingDefaultEnd }}</span> استفاده می‌شود.
          @if($bookingDefaultHoursFallback)
            <span class="status-pill status-warn">فال‌بک فعلاً روشن است</span>
          @else
            <span class="status-pill status-neutral">فال‌بک خاموش است</span>
          @endif
        </li>
        <li>
          <strong>استثناها:</strong>
          <span class="status-pill status-danger">تعطیل (closed)</span> کل آن روز را تعطیل می‌کند (ساعت لازم ندارد و خالی ذخیره می‌شود)؛
          <span class="status-pill status-warn">مسدود (blocked)</span> فقط همان بازهٔ زمانی را از اسلات‌های آن روز حذف می‌کند؛
          <span class="status-pill status-ok">ساعات اضافه (extra_hours)</span> همان بازه را به بازه‌های آن روز اضافه می‌کند
          (مثلاً پذیرش عصر پنجشنبه). استثنای بدون شعبه روی همهٔ شعبه‌ها و بدون خدمت روی همهٔ خدمات اثر می‌گذارد.
        </li>
        <li>
          <strong>ظرفیت و تداخل:</strong> ظرفیت هر اسلات از دستگاه (در صورت انتخاب) یا خدمت، تک‌نوبت‌بودن پزشک،
          و قاعدهٔ «هر بیمار فقط یک نوبت فعال هم‌پوشان در همهٔ شعبه‌ها» هم روی اسلات‌های نمایشی اعمال می‌شود.
        </li>
      </ol>
      <div class="text-muted">
        نکته: «بازهٔ کاری» یعنی پنجرهٔ تولید اسلات؛ خودِ نوبت‌های ثبت‌شده روی این پنجره قفل نمی‌شوند — تداخل نوبت‌ها جداگانه با ظرفیت و بافرها سنجیده می‌شود.
      </div>
    </div>
  </div>

  {{-- ===================== Weekly working hours ===================== --}}
  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">برنامهٔ هفتگی ({{ $workingHoursCount }} بازه)</h2>
      <span class="text-muted small">غیرفعال‌کردن، ردیف را پاک نمی‌کند؛ حذف برای همیشه است.</span>
    </div>

    <div class="p-3">
      @foreach($weekdayOrder as $weekday)
        <div class="mb-3">
          <div class="fw-bold mb-2">{{ $weekdayLabels[$weekday] ?? $weekday }}</div>

          @forelse($workingHoursByWeekday[$weekday] ?? [] as $hour)
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 border-bottom">
              <div>
                <div class="fw-semibold small" dir="ltr">{{ $formatTime($hour->starts_at) }} — {{ $formatTime($hour->ends_at) }}</div>
                <div class="text-muted" style="font-size: 11.5px;">
                  @if($hour->clinic_branch)
                    شعبه: {{ $hour->clinic_branch->name }}
                  @endif
                  @if($hour->service)
                    — خدمت: {{ $hour->service->name }}
                  @endif
                  @if($hour->device)
                    — دستگاه: {{ $hour->device->name }}
                  @endif
                  @if($hour->doctor_profile)
                    — پزشک: {{ $hour->doctor_profile->staff_user->name ?? '—' }}
                  @endif
                </div>
              </div>
              <div class="d-flex flex-wrap align-items-center gap-2">
                @if($hour->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif

                <form method="POST" action="{{ route('admin.schedules.working-hours.toggle', $hour) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <input type="hidden" name="return_branch_id" value="{{ $branchId ?? '' }}">
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $hour->is_active ? 'غیرفعال کن' : 'فعال کن' }}
                  </button>
                </form>

                <form method="POST" action="{{ route('admin.schedules.working-hours.destroy', $hour) }}" class="d-inline" onsubmit="return confirm('این بازهٔ کاری برای همیشه حذف شود؟');">
                  @csrf
                  @method('DELETE')
                  <input type="hidden" name="return_branch_id" value="{{ $branchId ?? '' }}">
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف</button>
                </form>
              </div>
            </div>
          @empty
            <div class="text-muted small py-1">بازهٔ کاری ثبت نشده است.</div>
          @endforelse
        </div>
      @endforeach
    </div>
  </div>

  {{-- ===================== Add working hour form ===================== --}}
  <div class="surface-card mb-3">
    <div class="surface-card-header">
      <h2 class="surface-card-title">افزودن بازهٔ کاری جدید</h2>
    </div>

    <form method="POST" action="{{ route('admin.schedules.working-hours.store') }}" class="row g-3" data-once-submit>
      @csrf
      <input type="hidden" name="return_branch_id" value="{{ $branchId ?? '' }}">

      <div class="col-12 col-md-4">
        <label for="wh_clinic_branch_id" class="form-label small text-muted mb-1">شعبه (الزامی)</label>
        <select id="wh_clinic_branch_id" name="clinic_branch_id" class="form-select @error('clinic_branch_id') is-invalid @enderror" required>
          <option value="">انتخاب شعبه…</option>
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}" @selected((string) old('clinic_branch_id', $branchId) === (string) $branch->id)>{{ $branch->name }}</option>
          @endforeach
        </select>
        @error('clinic_branch_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="wh_weekday" class="form-label small text-muted mb-1">روز هفته (الزامی)</label>
        <select id="wh_weekday" name="weekday" class="form-select @error('weekday') is-invalid @enderror" required>
          <option value="">انتخاب روز…</option>
          @foreach($weekdayOrder as $weekday)
            <option value="{{ $weekday }}" @selected((string) old('weekday') === (string) $weekday)>{{ $weekdayLabels[$weekday] ?? $weekday }}</option>
          @endforeach
        </select>
        @error('weekday')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">ترتیب شمسی: شنبه تا جمعه (در دیتابیس: یکشنبه = ۰ … شنبه = ۶).</div>
      </div>

      <div class="col-6 col-md-2">
        <label for="wh_starts_at" class="form-label small text-muted mb-1">ساعت شروع (الزامی)</label>
        <input type="time" id="wh_starts_at" name="starts_at" value="{{ old('starts_at') }}" class="form-control @error('starts_at') is-invalid @enderror" dir="ltr" required>
        @error('starts_at')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-2">
        <label for="wh_ends_at" class="form-label small text-muted mb-1">ساعت پایان (الزامی)</label>
        <input type="time" id="wh_ends_at" name="ends_at" value="{{ old('ends_at') }}" class="form-control @error('ends_at') is-invalid @enderror" dir="ltr" required>
        @error('ends_at')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="wh_service_id" class="form-label small text-muted mb-1">خدمت (اختیاری — خالی = همهٔ خدمات)</label>
        <select id="wh_service_id" name="service_id" class="form-select @error('service_id') is-invalid @enderror">
          <option value="">همهٔ خدمات</option>
          @foreach($services as $service)
            <option value="{{ $service->id }}" @selected((string) old('service_id') === (string) $service->id)>{{ $service->name }}@if(! $service->is_active) (غیرفعال)@endif</option>
          @endforeach
        </select>
        @error('service_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="wh_device_id" class="form-label small text-muted mb-1">دستگاه (اختیاری — خالی = همهٔ دستگاه‌ها)</label>
        <select id="wh_device_id" name="device_id" class="form-select @error('device_id') is-invalid @enderror">
          <option value="">همهٔ دستگاه‌ها</option>
          @foreach($devices as $device)
            <option value="{{ $device->id }}" @selected((string) old('device_id') === (string) $device->id)>{{ $device->name }}@if(! $device->is_active) (غیرفعال)@endif</option>
          @endforeach
        </select>
        @error('device_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="wh_doctor_profile_id" class="form-label small text-muted mb-1">پزشک (اختیاری — خالی = همهٔ پزشکان)</label>
        <select id="wh_doctor_profile_id" name="doctor_profile_id" class="form-select @error('doctor_profile_id') is-invalid @enderror">
          <option value="">همهٔ پزشکان</option>
          @foreach($doctors as $doctor)
            <option value="{{ $doctor->id }}" @selected((string) old('doctor_profile_id') === (string) $doctor->id)>
              {{ $doctor->staff_user->name ?? ('پزشک #' . $doctor->id) }}@if($doctor->specialty) — {{ $doctor->specialty }}@endif
            </option>
          @endforeach
        </select>
        @error('doctor_profile_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12">
        <div class="form-text mb-2">
          هم‌پوشانی: اگر در همان شعبه/خدمت/دستگاه/پزشک برای همان روز یک بازهٔ <strong>فعال</strong> با این ساعت‌ها هم‌پوشانی داشته باشد، ثبت رد می‌شود.
          برای ثبت بازهٔ جدید در ساعت مشابه، اول بازهٔ قبلی را غیرفعال یا حذف کنید. ساعت پایان باید بعد از ساعت شروع باشد.
        </div>
        <button type="submit" class="btn btn-taban-primary">افزودن بازهٔ کاری</button>
      </div>
    </form>
  </div>

  {{-- ===================== Schedule exceptions table ===================== --}}
  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">استثناهای برنامه ({{ $exceptions->count() }})</h2>
      <span class="text-muted small">تعطیلی، بلاک موقت یا ساعات اضافه برای یک تاریخ مشخص</span>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>تاریخ (شمسی)</th>
            <th>نوع</th>
            <th>ساعت</th>
            <th>شعبه</th>
            <th>خدمت / دستگاه / پزشک</th>
            <th>دلیل</th>
            <th>عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($exceptions as $exception)
            <tr>
              <td class="fw-bold">
                {{ $formatJalaliDate($exception->exception_date, 'Y/m/d') }}
                <div class="text-muted small" dir="ltr">{{ $exception->exception_date instanceof \DateTimeInterface ? $exception->exception_date->format('Y-m-d') : $exception->exception_date }}</div>
              </td>
              <td>
                @if($exception->type === 'closed')
                  <span class="status-pill status-danger">{{ $exceptionTypeLabels[$exception->type] ?? $exception->type }}</span>
                @elseif($exception->type === 'extra_hours')
                  <span class="status-pill status-ok">{{ $exceptionTypeLabels[$exception->type] ?? $exception->type }}</span>
                @else
                  <span class="status-pill status-warn">{{ $exceptionTypeLabels[$exception->type] ?? $exception->type }}</span>
                @endif
              </td>
              <td dir="ltr">
                @if($exception->starts_at || $exception->ends_at)
                  {{ $formatTime($exception->starts_at) }} — {{ $formatTime($exception->ends_at) }}
                @else
                  —
                @endif
              </td>
              <td>{{ $exception->clinic_branch->name ?? '—' }}</td>
              <td>
                <small class="text-muted">
                  @if($exception->service)
                    خدمت: {{ $exception->service->name }}
                  @endif
                  @if($exception->device)
                    — دستگاه: {{ $exception->device->name }}
                  @endif
                  @if($exception->doctor_profile)
                    — پزشک: {{ $exception->doctor_profile->staff_user->name ?? '—' }}
                  @endif
                  @if(! $exception->service && ! $exception->device && ! $exception->doctor_profile)
                    —
                  @endif
                </small>
              </td>
              <td>{{ $exception->reason ?: '—' }}</td>
              <td>
                <form method="POST" action="{{ route('admin.schedules.exceptions.destroy', $exception) }}" class="d-inline" onsubmit="return confirm('این استثنا حذف شود؟');">
                  @csrf
                  @method('DELETE')
                  <input type="hidden" name="return_branch_id" value="{{ $branchId ?? '' }}">
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف</button>
                </form>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-4">استثنایی ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  {{-- ===================== Add exception form ===================== --}}
  <div class="surface-card">
    <div class="surface-card-header">
      <h2 class="surface-card-title">افزودن استثنای جدید</h2>
    </div>

    <form method="POST" action="{{ route('admin.schedules.exceptions.store') }}" class="row g-3" id="scheduleExceptionForm" data-once-submit>
      @csrf
      <input type="hidden" name="return_branch_id" value="{{ $branchId ?? '' }}">

      <div class="col-12 col-md-4">
        <label for="exception_date_jalali" class="form-label small text-muted mb-1">تاریخ استثنا — شمسی (الزامی)</label>
        <input type="text"
               id="exception_date_jalali"
               name="exception_date_jalali"
               value="{{ old('exception_date_jalali') }}"
               class="form-control jalali-picker-input @error('exception_date') is-invalid @enderror @error('exception_date_jalali') is-invalid @enderror"
               data-jalali-picker
               data-target="#exception_date"
               autocomplete="off"
               placeholder="۱۴۰۵/۱۰/۱۱"
               required>
        <input type="hidden" id="exception_date" name="exception_date" value="{{ old('exception_date') }}">
        @error('exception_date')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        @error('exception_date_jalali')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
        <div class="form-text">تقویم شمسی آفلاین است — روی کادر بزنید یا تاریخ را تایپ کنید (مثلاً ۱۴۰۵/۱۰/۱۱). سرور هم تاریخ شمسی و هم میلادی را می‌پذیرد.</div>
      </div>

      <div class="col-12 col-md-4">
        <label for="exception_type" class="form-label small text-muted mb-1">نوع استثنا (الزامی)</label>
        <select id="exception_type" name="type" class="form-select @error('type') is-invalid @enderror" required>
          <option value="closed" @selected(old('type', 'closed') === 'closed')>تعطیل — کل روز (closed)</option>
          <option value="blocked" @selected(old('type') === 'blocked')>مسدود — حذف یک بازهٔ زمانی (blocked)</option>
          <option value="extra_hours" @selected(old('type') === 'extra_hours')>ساعات اضافه — افزودن بازه (extra_hours)</option>
        </select>
        @error('type')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-2" data-exception-time>
        <label for="exception_starts_at" class="form-label small text-muted mb-1">ساعت شروع</label>
        <input type="time" id="exception_starts_at" name="starts_at" value="{{ old('starts_at') }}" class="form-control @error('starts_at') is-invalid @enderror" dir="ltr">
        @error('starts_at')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-6 col-md-2" data-exception-time>
        <label for="exception_ends_at" class="form-label small text-muted mb-1">ساعت پایان</label>
        <input type="time" id="exception_ends_at" name="ends_at" value="{{ old('ends_at') }}" class="form-control @error('ends_at') is-invalid @enderror" dir="ltr">
        @error('ends_at')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="exception_clinic_branch_id" class="form-label small text-muted mb-1">شعبه (اختیاری — خالی = همهٔ شعبه‌ها)</label>
        <select id="exception_clinic_branch_id" name="clinic_branch_id" class="form-select @error('clinic_branch_id') is-invalid @enderror">
          <option value="" @selected($oldExceptionBranch === '')>همهٔ شعبه‌ها</option>
          @foreach($branches as $branch)
            <option value="{{ $branch->id }}" @selected($oldExceptionBranch === (string) $branch->id)>{{ $branch->name }}</option>
          @endforeach
        </select>
        @error('clinic_branch_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="exception_service_id" class="form-label small text-muted mb-1">خدمت (اختیاری — خالی = همهٔ خدمات)</label>
        <select id="exception_service_id" name="service_id" class="form-select @error('service_id') is-invalid @enderror">
          <option value="">همهٔ خدمات</option>
          @foreach($services as $service)
            <option value="{{ $service->id }}" @selected((string) old('service_id') === (string) $service->id)>{{ $service->name }}@if(! $service->is_active) (غیرفعال)@endif</option>
          @endforeach
        </select>
        @error('service_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="exception_device_id" class="form-label small text-muted mb-1">دستگاه (اختیاری — خالی = همهٔ دستگاه‌ها)</label>
        <select id="exception_device_id" name="device_id" class="form-select @error('device_id') is-invalid @enderror">
          <option value="">همهٔ دستگاه‌ها</option>
          @foreach($devices as $device)
            <option value="{{ $device->id }}" @selected((string) old('device_id') === (string) $device->id)>{{ $device->name }}@if(! $device->is_active) (غیرفعال)@endif</option>
          @endforeach
        </select>
        @error('device_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="exception_doctor_profile_id" class="form-label small text-muted mb-1">پزشک (اختیاری — خالی = همهٔ پزشکان)</label>
        <select id="exception_doctor_profile_id" name="doctor_profile_id" class="form-select @error('doctor_profile_id') is-invalid @enderror">
          <option value="">همهٔ پزشکان</option>
          @foreach($doctors as $doctor)
            <option value="{{ $doctor->id }}" @selected((string) old('doctor_profile_id') === (string) $doctor->id)>
              {{ $doctor->staff_user->name ?? ('پزشک #' . $doctor->id) }}@if($doctor->specialty) — {{ $doctor->specialty }}@endif
            </option>
          @endforeach
        </select>
        @error('doctor_profile_id')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="exception_reason" class="form-label small text-muted mb-1">دلیل (اختیاری)</label>
        <input type="text" id="exception_reason" name="reason" value="{{ old('reason') }}" maxlength="255" class="form-control @error('reason') is-invalid @enderror" placeholder="مثلاً تعطیلی رسمی، سرویس دستگاه MRI، پذیرش عصر پنجشنبه">
        @error('reason')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12">
        <div class="form-text mb-2">
          برای «تعطیل کل روز» نیازی به ساعت نیست و ساعت‌ها خالی (NULL) ذخیره می‌شوند؛ برای «مسدود» و «ساعات اضافه» هر دو ساعت شروع و پایان الزامی است و پایان باید بعد از شروع باشد.
        </div>
        <button type="submit" class="btn btn-taban-primary">افزودن استثنا</button>
      </div>
    </form>
  </div>
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
  <script>
    (function () {
      var typeSelect = document.getElementById('exception_type');
      var timeFields = document.querySelectorAll('[data-exception-time]');
      var timeInputs = [
        document.getElementById('exception_starts_at'),
        document.getElementById('exception_ends_at')
      ];

      function syncExceptionTimeFields() {
        if (!typeSelect) {
          return;
        }

        var isClosed = typeSelect.value === 'closed';

        for (var i = 0; i < timeFields.length; i++) {
          timeFields[i].style.display = isClosed ? 'none' : '';
        }

        for (var j = 0; j < timeInputs.length; j++) {
          if (!timeInputs[j]) {
            continue;
          }

          timeInputs[j].disabled = isClosed;
          timeInputs[j].required = !isClosed;
        }
      }

      if (typeSelect) {
        typeSelect.addEventListener('change', syncExceptionTimeFields);
        syncExceptionTimeFields();
      }

      // Prevent double-submit on the create forms (add working hour / add exception).
      var onceForms = document.querySelectorAll('form[data-once-submit]');

      for (var f = 0; f < onceForms.length; f++) {
        (function (form) {
          var submitting = false;

          form.addEventListener('submit', function (event) {
            if (submitting) {
              event.preventDefault();
              return;
            }

            submitting = true;

            var buttons = form.querySelectorAll('button[type="submit"]');

            for (var b = 0; b < buttons.length; b++) {
              if (!buttons[b].getAttribute('data-original-text')) {
                buttons[b].setAttribute('data-original-text', buttons[b].textContent);
              }

              buttons[b].disabled = true;
              buttons[b].textContent = 'در حال ذخیره…';
            }
          });
        })(onceForms[f]);
      }
    })();
  </script>
@endpush
