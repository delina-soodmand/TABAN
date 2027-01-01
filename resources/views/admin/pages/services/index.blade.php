@extends('admin.layouts.master')

@section('title', 'دسته‌ها و خدمات')
@section('page_title', 'دسته‌ها و خدمات')
@section('page_subtitle', 'مدیریت کامل دسته‌ها و خدمات — قیمت (تومان)، بیعانه، مدت، تخفیف آنلاین، دستگاه‌ها و فعال بودن — مبالغ در دیتابیس به ریال ذخیره می‌شوند')

@section('page_actions')
  <a href="{{ route('admin.services.create') }}" class="btn btn-taban-primary">+ افزودن خدمت</a>
@endsection

@section('content')
  @php
    $toToman = function ($rial) {
      return (int) round(((float) $rial) / 10);
    };
    $devices = $devices ?? collect();
  @endphp

  {{-- Categories --}}
  <div class="surface-card mb-3 p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">دسته‌های خدمات ({{ $categories->count() }})</h2>
    </div>

    <div class="px-3 pb-3">
      <details>
        <summary class="small fw-semibold" style="cursor: pointer;">+ افزودن دستهٔ جدید</summary>

        <form method="POST" action="{{ route('admin.services.categories.store') }}" class="mt-3">
          @csrf
          <div class="row g-3 align-items-end">
            <div class="col-12 col-md-3">
              <label for="new-category-name" class="form-label small text-muted mb-1">نام دسته (الزامی)</label>
              <input type="text"
                     id="new-category-name"
                     name="name"
                     value="{{ old('name') }}"
                     class="form-control @error('name') is-invalid @enderror"
                     maxlength="190"
                     placeholder="مثلاً رادیوگرافی">
            </div>
            <div class="col-12 col-md-3">
              <label for="new-category-slug" class="form-label small text-muted mb-1">نامک / slug (اختیاری — خودکار ساخته می‌شود)</label>
              <input type="text"
                     id="new-category-slug"
                     name="slug"
                     value="{{ old('slug') }}"
                     class="form-control @error('slug') is-invalid @enderror"
                     dir="ltr"
                     maxlength="190"
                     placeholder="xray">
            </div>
            <div class="col-12 col-md-4">
              <label for="new-category-description" class="form-label small text-muted mb-1">توضیح (اختیاری)</label>
              <input type="text"
                     id="new-category-description"
                     name="description"
                     value="{{ old('description') }}"
                     class="form-control @error('description') is-invalid @enderror"
                     maxlength="1000">
            </div>
            <div class="col-12 col-md-2">
              <input type="hidden" name="is_active" value="0">
              <div class="form-check mb-2">
                <input type="checkbox"
                       class="form-check-input"
                       id="new-category-active"
                       name="is_active"
                       value="1"
                       @checked((bool) old('is_active', true))>
                <label class="form-check-label small" for="new-category-active">فعال باشد</label>
              </div>
              <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 w-100">ثبت دسته</button>
            </div>
          </div>
          @error('name')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
          @error('slug')
            <div class="text-danger small mt-1">{{ $message }}</div>
          @enderror
        </form>
      </details>
    </div>

    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام دسته</th>
            <th>نامک (slug)</th>
            <th>تعداد خدمات</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($categories as $category)
            <tr>
              <td class="fw-semibold">{{ $category->name }}</td>
              <td dir="ltr"><small>{{ $category->slug }}</small></td>
              <td>{{ $category->services_count }} خدمت</td>
              <td>
                @if($category->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end text-nowrap">
                <form method="POST" action="{{ route('admin.services.categories.toggle', $category) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $category->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>
            <tr>
              <td colspan="5" class="py-2">
                <details>
                  <summary class="small fw-semibold" style="cursor: pointer;">ویرایش دستهٔ «{{ $category->name }}»</summary>

                  <form method="POST" action="{{ route('admin.services.categories.update', $category) }}" class="mt-2">
                    @csrf
                    @method('PATCH')

                    <div class="row g-2 align-items-end">
                      <div class="col-12 col-md-3">
                        <label for="category-name-{{ $category->id }}" class="form-label small text-muted mb-1">نام دسته (الزامی)</label>
                        <input type="text"
                               id="category-name-{{ $category->id }}"
                               name="name"
                               value="{{ $category->name }}"
                               class="form-control"
                               maxlength="190">
                      </div>
                      <div class="col-12 col-md-3">
                        <label for="category-slug-{{ $category->id }}" class="form-label small text-muted mb-1">نامک (slug)</label>
                        <input type="text"
                               id="category-slug-{{ $category->id }}"
                               name="slug"
                               value="{{ $category->slug }}"
                               class="form-control"
                               dir="ltr"
                               maxlength="190">
                      </div>
                      <div class="col-12 col-md-4">
                        <label for="category-description-{{ $category->id }}" class="form-label small text-muted mb-1">توضیح</label>
                        <input type="text"
                               id="category-description-{{ $category->id }}"
                               name="description"
                               value="{{ $category->description }}"
                               class="form-control"
                               maxlength="1000">
                      </div>
                      <div class="col-12 col-md-2">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check mb-2">
                          <input type="checkbox"
                                 class="form-check-input"
                                 id="category-active-{{ $category->id }}"
                                 name="is_active"
                                 value="1"
                                 @checked($category->is_active)>
                          <label class="form-check-label small" for="category-active-{{ $category->id }}">فعال باشد</label>
                        </div>
                        <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 w-100">ذخیره</button>
                      </div>
                    </div>
                  </form>
                </details>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="5" class="text-center text-muted py-4">دسته‌ای ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  {{-- Filters --}}
  <form method="GET" action="{{ route('admin.services.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small text-muted mb-1" for="services-q">جستجو</label>
        <input type="text" id="services-q" name="q" value="{{ $search }}" class="form-control" placeholder="نام، کد یا توضیح خدمت">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small text-muted mb-1" for="services-category">دسته</label>
        <select id="services-category" name="category_id" class="form-select">
          <option value="">همه دسته‌ها</option>
          @foreach($categories as $category)
            <option value="{{ $category->id }}" @selected((int) $categoryId === (int) $category->id)>{{ $category->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small text-muted mb-1" for="services-state">وضعیت</label>
        <select id="services-state" name="state" class="form-select">
          <option value="">همه</option>
          <option value="active" @selected($state === 'active')>فعال</option>
          <option value="inactive" @selected($state === 'inactive')>غیرفعال</option>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">اعمال فیلتر</button>
      </div>
    </div>
  </form>

  {{-- Services --}}
  @forelse($services as $service)
    @php
      $selectedDeviceIds = $service->devices->pluck('id')->map(static fn ($id) => (int) $id)->all();
    @endphp

    <div class="surface-card mb-3">
      <div class="surface-card-header">
        <div>
          <h2 class="surface-card-title">{{ $service->name }} <small class="text-muted" dir="ltr">({{ $service->code }})</small></h2>
          <div class="text-muted small">
            دسته: {{ $service->service_category->name ?? 'بدون دسته' }}
            — مدت: {{ $service->duration_minutes }} دقیقه
            — قیمت: <span class="fw-semibold">{{ number_format($toToman($service->price)) }} تومان</span>
            — بیعانه: {{ number_format($toToman($service->deposit_amount)) }} تومان
            — {{ $service->appointments_count }} نوبت / {{ $service->devices_count }} دستگاه
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
          @if($service->is_active)
            <span class="status-pill status-ok">فعال</span>
          @else
            <span class="status-pill status-neutral">غیرفعال</span>
          @endif
          @if($service->online_discount_percent !== null)
            <span class="status-pill status-info">تخفیف آنلاین: {{ (float) $service->online_discount_percent }}٪</span>
          @endif
          @if($service->online_booking_enabled === null || $service->online_booking_enabled)
            <span class="status-pill status-accent">رزرو آنلاین فعال</span>
          @else
            <span class="status-pill status-neutral">رزرو آنلاین بسته</span>
          @endif

          <form method="POST" action="{{ route('admin.services.toggle', $service) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
              {{ $service->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
            </button>
          </form>

          <form method="POST" action="{{ route('admin.services.destroy', $service) }}">
            @csrf
            @method('DELETE')
            <button type="submit"
                    class="btn btn-taban-soft btn-sm py-1 px-2 text-danger"
                    data-confirm="خدمت «{{ $service->name }}» حذف (بایگانی) شود؟ (اگر نوبت یا ساعت کاری داشته باشد حذف انجام نمی‌شود.)">
              حذف
            </button>
          </form>
        </div>
      </div>

      <details>
        <summary class="small fw-semibold" style="cursor: pointer;">ویرایش کامل خدمت (قیمت، بیعانه، مشخصات، تنظیمات و دستگاه‌ها)</summary>

        <form method="POST" action="{{ route('admin.services.update', $service) }}" class="mt-3">
          @csrf
          @method('PATCH')

          <div class="row g-3">
            <div class="col-12 col-md-5">
              <label for="name-{{ $service->id }}" class="form-label small text-muted mb-1">نام خدمت (الزامی)</label>
              <input type="text"
                     id="name-{{ $service->id }}"
                     name="name"
                     value="{{ $service->name }}"
                     class="form-control"
                     maxlength="190"
                     required>
            </div>
            <div class="col-6 col-md-3">
              <label for="code-{{ $service->id }}" class="form-label small text-muted mb-1">کد خدمت (یکتا)</label>
              <input type="text"
                     id="code-{{ $service->id }}"
                     name="code"
                     value="{{ $service->code }}"
                     class="form-control"
                     dir="ltr"
                     maxlength="64"
                     required>
            </div>
            <div class="col-6 col-md-4">
              <label for="category-{{ $service->id }}" class="form-label small text-muted mb-1">دسته</label>
              <select id="category-{{ $service->id }}" name="service_category_id" class="form-select">
                <option value="">بدون دسته</option>
                @foreach($categories as $category)
                  <option value="{{ $category->id }}" @selected((int) $service->service_category_id === (int) $category->id)>{{ $category->name }}</option>
                @endforeach
              </select>
            </div>

            <div class="col-6 col-md-3">
              <label for="price-{{ $service->id }}" class="form-label small text-muted mb-1">قیمت (تومان)</label>
              <input type="text"
                     id="price-{{ $service->id }}"
                     name="price_toman"
                     value="{{ $toToman($service->price) }}"
                     class="form-control"
                     dir="ltr"
                     inputmode="numeric"
                     required>
            </div>
            <div class="col-6 col-md-3">
              <label for="deposit-{{ $service->id }}" class="form-label small text-muted mb-1">بیعانه (تومان)</label>
              <input type="text"
                     id="deposit-{{ $service->id }}"
                     name="deposit_toman"
                     value="{{ $toToman($service->deposit_amount) }}"
                     class="form-control"
                     dir="ltr"
                     inputmode="numeric"
                     required>
            </div>
            <div class="col-6 col-md-3">
              <label for="duration-{{ $service->id }}" class="form-label small text-muted mb-1">مدت (دقیقه)</label>
              <input type="number"
                     id="duration-{{ $service->id }}"
                     name="duration_minutes"
                     value="{{ $service->duration_minutes }}"
                     class="form-control"
                     min="5"
                     max="600"
                     dir="ltr"
                     required>
            </div>
            <div class="col-6 col-md-3">
              <label for="discount-{{ $service->id }}" class="form-label small text-muted mb-1">تخفیف آنلاین (٪) — خالی = پیش‌فرض کلینیک</label>
              <input type="text"
                     id="discount-{{ $service->id }}"
                     name="online_discount_percent"
                     value="{{ $service->online_discount_percent !== null ? (float) $service->online_discount_percent : '' }}"
                     class="form-control"
                     dir="ltr"
                     placeholder="پیش‌فرض کلینیک">
            </div>

            <div class="col-6 col-md-3">
              <label for="buffer-before-{{ $service->id }}" class="form-label small text-muted mb-1">بافر قبل از نوبت (دقیقه)</label>
              <input type="number"
                     id="buffer-before-{{ $service->id }}"
                     name="buffer_before_minutes"
                     value="{{ (int) $service->buffer_before_minutes }}"
                     class="form-control"
                     min="0"
                     max="240"
                     dir="ltr">
            </div>
            <div class="col-6 col-md-3">
              <label for="buffer-after-{{ $service->id }}" class="form-label small text-muted mb-1">بافر بعد از نوبت (دقیقه)</label>
              <input type="number"
                     id="buffer-after-{{ $service->id }}"
                     name="buffer_after_minutes"
                     value="{{ (int) $service->buffer_after_minutes }}"
                     class="form-control"
                     min="0"
                     max="240"
                     dir="ltr">
            </div>
            <div class="col-6 col-md-3">
              <label for="capacity-{{ $service->id }}" class="form-label small text-muted mb-1">ظرفیت هر اسلات</label>
              <input type="number"
                     id="capacity-{{ $service->id }}"
                     name="capacity_per_slot"
                     value="{{ (int) $service->capacity_per_slot }}"
                     class="form-control"
                     min="1"
                     max="100"
                     dir="ltr">
            </div>
            <div class="col-6 col-md-3">
              <label for="lead-{{ $service->id }}" class="form-label small text-muted mb-1">مهلت رزرو (دقیقه قبل از نوبت)</label>
              <input type="number"
                     id="lead-{{ $service->id }}"
                     name="booking_lead_time_minutes"
                     value="{{ (int) $service->booking_lead_time_minutes }}"
                     class="form-control"
                     min="0"
                     max="10080"
                     dir="ltr">
            </div>
            <div class="col-6 col-md-3">
              <label for="cancel-{{ $service->id }}" class="form-label small text-muted mb-1">مهلت لغو (ساعت) — خالی = بدون محدودیت</label>
              <input type="number"
                     id="cancel-{{ $service->id }}"
                     name="cancellation_deadline_hours"
                     value="{{ $service->cancellation_deadline_hours !== null ? (int) $service->cancellation_deadline_hours : '' }}"
                     class="form-control"
                     min="1"
                     max="720"
                     dir="ltr">
            </div>

            <div class="col-12 col-md-6">
              <label for="description-{{ $service->id }}" class="form-label small text-muted mb-1">توضیحات خدمت</label>
              <textarea id="description-{{ $service->id }}"
                        name="description"
                        rows="2"
                        class="form-control"
                        maxlength="2000">{{ $service->description }}</textarea>
            </div>
            <div class="col-12 col-md-6">
              <label for="prep-{{ $service->id }}" class="form-label small text-muted mb-1">راهنمای آماده‌سازی بیمار (ناشتا، پروتز، کلیه و ...)</label>
              <textarea id="prep-{{ $service->id }}"
                        name="prep_instructions"
                        rows="2"
                        class="form-control"
                        maxlength="2000">{{ $service->prep_instructions }}</textarea>
            </div>

            <div class="col-12">
              <div class="row g-2">
                <div class="col-12 col-md-4 col-lg-3">
                  <input type="hidden" name="is_active" value="0">
                  <div class="form-check">
                    <input type="checkbox"
                           class="form-check-input"
                           id="active-{{ $service->id }}"
                           name="is_active"
                           value="1"
                           @checked($service->is_active)>
                    <label class="form-check-label small" for="active-{{ $service->id }}">خدمت فعال است</label>
                  </div>
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                  <input type="hidden" name="online_booking_enabled" value="0">
                  <div class="form-check">
                    <input type="checkbox"
                           class="form-check-input"
                           id="online-{{ $service->id }}"
                           name="online_booking_enabled"
                           value="1"
                           @checked($service->online_booking_enabled === null ? true : (bool) $service->online_booking_enabled)>
                    <label class="form-check-label small" for="online-{{ $service->id }}">رزرو آنلاین فعال باشد</label>
                  </div>
                </div>
                <div class="col-12 col-md-4 col-lg-2">
                  <input type="hidden" name="requires_phone_call" value="0">
                  <div class="form-check">
                    <input type="checkbox"
                           class="form-check-input"
                           id="phone-call-{{ $service->id }}"
                           name="requires_phone_call"
                           value="1"
                           @checked($service->requires_phone_call)>
                    <label class="form-check-label small" for="phone-call-{{ $service->id }}">نیاز به تماس تلفنی</label>
                  </div>
                </div>
                <div class="col-12 col-md-4 col-lg-2">
                  <input type="hidden" name="requires_extra_info_form" value="0">
                  <div class="form-check">
                    <input type="checkbox"
                           class="form-check-input"
                           id="extra-form-{{ $service->id }}"
                           name="requires_extra_info_form"
                           value="1"
                           @checked($service->requires_extra_info_form)>
                    <label class="form-check-label small" for="extra-form-{{ $service->id }}">نیاز به فرم تکمیلی</label>
                  </div>
                </div>
                <div class="col-12 col-md-4 col-lg-2">
                  <input type="hidden" name="requires_referral" value="0">
                  <div class="form-check">
                    <input class="form-check-input"
                           type="checkbox"
                           id="referral-{{ $service->id }}"
                           name="requires_referral"
                           value="1"
                           @checked($service->requires_referral)>
                    <label class="form-check-label small" for="referral-{{ $service->id }}">نیاز به معرفی‌نامه</label>
                  </div>
                </div>
              </div>
            </div>

            @if($devices->isNotEmpty())
              <div class="col-12">
                <input type="hidden" name="devices_submitted" value="1">
                <div class="form-label small text-muted mb-1">دستگاه‌های مرتبط با این خدمت (اختیاری — در جدول service_device ذخیره می‌شود)</div>
                <div class="row g-2">
                  @foreach($devices as $deviceOption)
                    <div class="col-12 col-sm-6 col-lg-4">
                      <div class="form-check">
                        <input type="checkbox"
                               class="form-check-input"
                               id="device-{{ $service->id }}-{{ $deviceOption->id }}"
                               name="devices[]"
                               value="{{ $deviceOption->id }}"
                               @checked(in_array((int) $deviceOption->id, $selectedDeviceIds, true))>
                        <label class="form-check-label small" for="device-{{ $service->id }}-{{ $deviceOption->id }}">
                          {{ $deviceOption->name }}
                          @if(! $deviceOption->is_active)
                            <span class="text-muted">(غیرفعال)</span>
                          @endif
                        </label>
                      </div>
                    </div>
                  @endforeach
                </div>
              </div>
            @endif
          </div>

          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 mt-3">ذخیره تغییرات این خدمت</button>
        </form>
      </details>
    </div>
  @empty
    <div class="surface-card text-center text-muted py-5">
      خدمتی با این فیلتر پیدا نشد.
    </div>
  @endforelse

  @if(method_exists($services, 'links'))
    <div class="d-flex justify-content-center">
      {{ $services->withQueryString()->links() }}
    </div>
  @endif
@endsection
