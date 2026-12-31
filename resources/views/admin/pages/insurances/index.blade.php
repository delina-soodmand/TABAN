@extends('admin.layouts.master')

@section('title', 'شرکت‌های بیمه')
@section('page_title', 'شرکت‌های بیمه')
@section('page_subtitle', 'بیمه‌های تکمیلی (insurance_companies) و تعداد بیمه‌نامه‌های ثبت‌شده برای هر شرکت')

@section('content')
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

  <div class="surface-card p-0 overflow-hidden">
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
                <form method="POST" action="{{ route('admin.insurances.toggle', $company) }}">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $company->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>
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
@endsection
