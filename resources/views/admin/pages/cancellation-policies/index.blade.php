@extends('admin.layouts.master')

@section('title', 'قوانین لغو نوبت')
@section('page_title', 'قوانین لغو نوبت')
@section('page_subtitle', 'قوانین لغو و بازگشت وجه (cancellation_policies) — مبلغ «ثابت» در دیتابیس به ریال است و اینجا به تومان نمایش داده می‌شود')

@section('content')
  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام قانون</th>
            <th>مهلت لغو رایگان (ساعت)</th>
            <th>نوع بازگشت وجه</th>
            <th>مقدار بازگشت</th>
            <th>نوبت‌های مرتبط</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($policies as $policy)
            <tr>
              <td class="fw-semibold">{{ $policy->name }}</td>
              <td>{{ $policy->free_cancellation_before_hours }} ساعت</td>
              <td>{{ $refundTypeLabels[$policy->refund_type] ?? $policy->refund_type }}</td>
              <td>
                @if($policy->refund_type === 'percentage')
                  {{ (float) $policy->refund_value }}٪
                @elseif($policy->refund_type === 'fixed')
                  {{ number_format((int) round(((float) $policy->refund_value) / 10)) }} تومان
                @elseif($policy->refund_type === 'full')
                  بازگشت کامل مبلغ پرداختی
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td>{{ $policy->appointments_count }}</td>
              <td>
                @if($policy->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end">
                <form method="POST" action="{{ route('admin.cancellation-policies.toggle', $policy) }}">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $policy->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">قانون لغوی ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
@endsection
