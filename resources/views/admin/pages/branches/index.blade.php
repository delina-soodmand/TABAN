@extends('admin.layouts.master')

@section('title', 'شعبه‌ها')
@section('page_title', 'شعبه‌ها')
@section('page_subtitle', 'شعبه‌های کلینیک (clinic_branches)، دستگاه‌ها و نوبت‌های هر شعبه')

@section('content')
  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام شعبه</th>
            <th>کد</th>
            <th>تلفن</th>
            <th>نشانی</th>
            <th>دستگاه</th>
            <th>نوبت</th>
            <th>ساعات کاری</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($branches as $branch)
            <tr>
              <td class="fw-semibold">{{ $branch->name }}</td>
              <td dir="ltr"><span class="status-pill status-neutral">{{ $branch->code }}</span></td>
              <td dir="ltr">{{ $branch->phone ?: '—' }}</td>
              <td>{{ $branch->address ?: '—' }}</td>
              <td>{{ $branch->devices_count }}</td>
              <td>{{ $branch->appointments_count }}</td>
              <td>{{ $branch->working_hours_count }}</td>
              <td>
                @if($branch->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end">
                <form method="POST" action="{{ route('admin.branches.toggle', $branch) }}">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $branch->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="9" class="text-center text-muted py-5">شعبه‌ای ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
