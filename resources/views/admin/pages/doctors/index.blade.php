@extends('admin.layouts.master')

@section('title', 'پزشکان')
@section('page_title', 'پزشکان')
@section('page_subtitle', 'پروفایل پزشکان (doctor_profiles) — تخصص، مدرک، کد نظام پزشکی، رزرو و مدیریت کامل')

@section('page_actions')
  <a href="{{ route('admin.doctors.create') }}" class="btn btn-taban-primary">+ افزودن پزشک</a>
@endsection

@section('content')
  <form method="GET" action="{{ route('admin.doctors.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="doctors-q" class="form-label small text-muted mb-1">جستجو</label>
        <input type="text"
               id="doctors-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="نام پزشک، تخصص، مدرک یا کد نظام پزشکی">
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
            <th>پزشک</th>
            <th>تخصص</th>
            <th>مدرک</th>
            <th>کد نظام پزشکی</th>
            <th>نوبت / ساعت کاری</th>
            <th>رزرو</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($doctors as $doctor)
            <tr>
              <td>
                <div class="fw-semibold">{{ $doctor->staff_user->name ?? '—' }}</div>
                <small class="text-muted" dir="ltr">{{ $doctor->staff_user->phone ?? '' }}</small>
              </td>
              <td>{{ $doctor->specialty ?: '—' }}</td>
              <td>{{ $doctor->degree ?: '—' }}</td>
              <td dir="ltr">{{ $doctor->medical_council_code ?: '—' }}</td>
              <td>
                <span class="status-pill status-info">{{ $doctor->appointments_count }} نوبت</span>
                <span class="status-pill status-neutral">{{ $doctor->working_hours_count }} ساعت</span>
              </td>
              <td>
                @if($doctor->is_bookable)
                  <span class="status-pill status-ok">قابل رزرو</span>
                @else
                  <span class="status-pill status-neutral">رزرو بسته</span>
                @endif
              </td>
              <td class="text-end text-nowrap">
                <a href="{{ route('admin.doctors.edit', $doctor) }}" class="btn btn-taban-soft btn-sm py-1 px-2">ویرایش</a>

                <form method="POST" action="{{ route('admin.doctors.toggle', $doctor) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $doctor->is_bookable ? 'بستن رزرو' : 'فعال کردن رزرو' }}
                  </button>
                </form>

                <form method="POST" action="{{ route('admin.doctors.destroy', $doctor) }}" class="d-inline">
                  @csrf
                  @method('DELETE')
                  <button type="submit"
                          class="btn btn-taban-soft btn-sm py-1 px-2 text-danger"
                          data-confirm="پروفایل پزشک «{{ $doctor->staff_user->name ?? '' }}» حذف شود؟ (اگر نوبت یا ساعت کاری داشته باشد حذف انجام نمی‌شود.)">
                    حذف
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">
                پزشکی با این جستجو پیدا نشد.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($doctors, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $doctors->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
