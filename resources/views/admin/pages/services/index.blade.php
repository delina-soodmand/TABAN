@extends('admin.layouts.master')

@section('title', 'دسته‌ها و خدمات')
@section('page_title', 'دسته‌ها و خدمات')
@section('page_subtitle', 'مدیریت قیمت (تومان)، بیعانه، مدت، تخفیف آنلاین و فعال بودن خدمات — مبالغ در دیتابیس به ریال ذخیره می‌شوند')

@section('content')
  @php
    $toToman = function ($rial) {
      return (int) round(((float) $rial) / 10);
    };
  @endphp

  {{-- Categories --}}
  <div class="surface-card mb-3 p-0 overflow-hidden">
    <div class="surface-card-header px-3 pt-3">
      <h2 class="surface-card-title">دسته‌های خدمات ({{ $categories->count() }})</h2>
    </div>
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام دسته</th>
            <th>نامک (slug)</th>
            <th>تعداد خدمات</th>
            <th>وضعیت</th>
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
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="4" class="text-center text-muted py-4">دسته‌ای ثبت نشده است.</td>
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
        </div>
      </div>

      <details>
        <summary class="small fw-semibold" style="cursor: pointer;">ویرایش سریع قیمت، بیعانه و تنظیمات این خدمت</summary>

        <form method="POST" action="{{ route('admin.services.update', $service) }}" class="mt-3">
          @csrf
          @method('PATCH')

          <div class="row g-3">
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
            <div class="col-12 col-md-3">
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
            <div class="col-12 col-md-3">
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
