@extends('admin.layouts.master')

@section('title', 'شرکت‌های بیمه')
@section('page_title', 'شرکت‌های بیمه')
@section('page_subtitle', 'بیمه‌های تکمیلی (insurance_companies) و تعداد بیمه‌نامه‌های ثبت‌شده برای هر شرکت — افزودن، ویرایش، حذف و فعال/غیرفعال‌کردن')

@php
  $staffUser = auth('staff')->user();
  $canManageInsurances = $staffUser && method_exists($staffUser, 'hasPermission') && $staffUser->hasPermission('insurances.manage');
@endphp

@section('page_actions')
  @if(Route::has('admin.exports.insurances'))
    <a href="{{ route('admin.exports.insurances', request()->query()) }}" class="btn btn-taban-soft">خروجی اکسل (CSV)</a>
  @endif
  @if($canManageInsurances)
    <a href="#insuranceCreateCard" class="btn btn-taban-primary">+ شرکت بیمهٔ جدید</a>
  @endif
@endsection

@section('content')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('insurances.manage');

    $openEditId = old('form_name') === 'insurance_update' ? (int) old('insurance_company_id') : 0;
    $oldCreate = old('form_name') === 'insurance_create';
  @endphp

  <div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="کل شرکت‌های بیمه" :value="$totalCount" meta="ثبت‌شده در سامانه" accent />
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="بیمه‌های فعال" :value="$activeCount" meta="قابل انتخاب برای بیماران" />
    </div>
    <div class="col-12 col-sm-6 col-xl-4">
      <x-admin.kpi-card label="نتایج این جستجو" :value="$companies->total()" meta="تعداد شرکت‌های نمایش‌داده‌شده" />
    </div>
  </div>

  <form method="GET" action="{{ route('admin.insurances.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="insurances-q" class="form-label small text-muted mb-1">جستجو</label>
        <input type="text" id="insurances-q" name="q" value="{{ $search }}" class="form-control" placeholder="نام شرکت، کد یا تلفن">
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام شرکت بیمه</th>
            <th>کد</th>
            <th>تلفن</th>
            <th>بیمه‌نامه‌های ثبت‌شده</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($companies as $company)
            <tr>
              <td class="fw-semibold">{{ $company->name }}</td>
              <td dir="ltr">{{ $company->code ?: '—' }}</td>
              <td dir="ltr">{{ $company->phone ?: '—' }}</td>
              <td>
                <span class="status-pill status-neutral">{{ $company->patient_insurances_count }} مورد</span>
              </td>
              <td>
                @if($company->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end">
                <form method="POST" action="{{ route('admin.insurances.toggle', $company) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $company->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>

            @if($canManage)
              @php
                $isOpen = $openEditId === (int) $company->id;
                $val = static function (string $key, $default) use ($isOpen) {
                    return $isOpen ? old($key, $default) : $default;
                };
              @endphp
              <tr>
                <td colspan="6" class="border-0 pt-0">
                  <details @if($isOpen) open @endif>
                    <summary class="small fw-semibold" style="cursor: pointer;">ویرایش یا حذف بیمهٔ «{{ $company->name }}»</summary>

                    <form method="POST" action="{{ route('admin.insurances.update', $company) }}" class="row g-3 mt-2">
                      @csrf
                      @method('PATCH')
                      <input type="hidden" name="form_name" value="insurance_update">
                      <input type="hidden" name="insurance_company_id" value="{{ $company->id }}">

                      <div class="col-12 col-md-5">
                        <label for="insurance-name-{{ $company->id }}" class="form-label small text-muted mb-1">نام شرکت بیمه (الزامی)</label>
                        <input type="text"
                               id="insurance-name-{{ $company->id }}"
                               name="name"
                               value="{{ $val('name', $company->name) }}"
                               class="form-control @error('name') is-invalid @enderror"
                               maxlength="255"
                               required>
                      </div>

                      <div class="col-6 col-md-3">
                        <label for="insurance-code-{{ $company->id }}" class="form-label small text-muted mb-1">کد (اختیاری، یکتا)</label>
                        <input type="text"
                               id="insurance-code-{{ $company->id }}"
                               name="code"
                               value="{{ $val('code', $company->code) }}"
                               class="form-control @error('code') is-invalid @enderror"
                               dir="ltr"
                               maxlength="100"
                               placeholder="IRAN">
                      </div>

                      <div class="col-6 col-md-2">
                        <label for="insurance-phone-{{ $company->id }}" class="form-label small text-muted mb-1">تلفن (اختیاری)</label>
                        <input type="text"
                               id="insurance-phone-{{ $company->id }}"
                               name="phone"
                               value="{{ $val('phone', $company->phone) }}"
                               class="form-control @error('phone') is-invalid @enderror"
                               dir="ltr"
                               maxlength="20">
                      </div>

                      <div class="col-6 col-md-2">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check mt-4 pt-1">
                          <input type="checkbox"
                                 class="form-check-input"
                                 id="insurance-active-{{ $company->id }}"
                                 name="is_active"
                                 value="1"
                                 @checked((string) $val('is_active', $company->is_active ? '1' : '0') === '1')>
                          <label class="form-check-label small" for="insurance-active-{{ $company->id }}">فعال است</label>
                        </div>
                      </div>

                      <div class="col-12">
                        <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ذخیرهٔ تغییرات بیمه</button>
                      </div>
                    </form>

                    <form method="POST"
                          action="{{ route('admin.insurances.destroy', $company) }}"
                          class="mt-2"
                          onsubmit="return confirm('این شرکت بیمه برای همیشه حذف شود؟ این کار قابل بازگشت نیست.');">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف شرکت بیمه</button>
                    </form>
                  </details>
                </td>
              </tr>
            @endif
          @empty
            <tr data-empty-row>
              <td colspan="6" class="text-center text-muted py-5">شرکت بیمه‌ای پیدا نشد.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($companies, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $companies->withQueryString()->links() }}
      </div>
    @endif
  </div>

  @if($canManage)
    <div class="surface-card" id="insuranceCreateCard">
      <details @if($oldCreate) open @endif>
        <summary class="fw-bold" style="cursor: pointer;">افزودن شرکت بیمهٔ جدید</summary>

        <form method="POST" action="{{ route('admin.insurances.store') }}" class="row g-3 mt-2">
          @csrf
          <input type="hidden" name="form_name" value="insurance_create">

          <div class="col-12 col-md-5">
            <label for="new-insurance-name" class="form-label small text-muted mb-1">نام شرکت بیمه (الزامی)</label>
            <input type="text"
                   id="new-insurance-name"
                   name="name"
                   value="{{ $oldCreate ? old('name') : '' }}"
                   class="form-control @error('name') is-invalid @enderror"
                   maxlength="255"
                   placeholder="مثلاً بیمهٔ تکمیلی ایران"
                   required>
            @error('name')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-insurance-code" class="form-label small text-muted mb-1">کد (اختیاری، یکتا)</label>
            <input type="text"
                   id="new-insurance-code"
                   name="code"
                   value="{{ $oldCreate ? old('code') : '' }}"
                   class="form-control @error('code') is-invalid @enderror"
                   dir="ltr"
                   maxlength="100"
                   placeholder="IRAN">
            @error('code')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <label for="new-insurance-phone" class="form-label small text-muted mb-1">تلفن (اختیاری)</label>
            <input type="text"
                   id="new-insurance-phone"
                   name="phone"
                   value="{{ $oldCreate ? old('phone') : '' }}"
                   class="form-control @error('phone') is-invalid @enderror"
                   dir="ltr"
                   maxlength="20"
                   placeholder="02188888888">
            @error('phone')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
            <div class="form-text">ارقام فارسی/عربی خودکار به لاتین تبدیل می‌شود.</div>
          </div>

          <div class="col-6 col-md-2">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check mt-4 pt-1">
              <input type="checkbox"
                     class="form-check-input"
                     id="new-insurance-active"
                     name="is_active"
                     value="1"
                     @checked(! $oldCreate || (string) old('is_active', '1') === '1')>
              <label class="form-check-label small" for="new-insurance-active">فعال است</label>
            </div>
          </div>

          <div class="col-12">
            <button type="submit" class="btn btn-taban-primary">ثبت شرکت بیمه</button>
            <span class="text-muted small ms-2">شرکت بیمه‌ای که بیمه‌نامهٔ بیمار دارد حذف نمی‌شود؛ به‌جای حذف، غیرفعالش کنید.</span>
          </div>
        </form>
      </details>
    </div>
  @endif
@endsection
