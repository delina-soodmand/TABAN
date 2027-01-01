@extends('admin.layouts.master')

@section('title', 'ویرایش تخفیف')
@section('page_title', 'ویرایش تخفیف')
@section('page_subtitle', '«' . $discount->name . '» — تغییر مقدار، بازهٔ اعتبار، سقف‌ها و وضعیت تخفیف')

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@section('page_actions')
  <a href="{{ route('admin.discounts.show', $discount) }}" class="btn btn-taban-soft">نمایش تخفیف</a>
  <a href="{{ route('admin.discounts.index') }}" class="btn btn-taban-soft">بازگشت به فهرست</a>
@endsection

@section('content')
  @include('admin.pages.discounts._form', [
    'discount' => $discount,
    'action' => route('admin.discounts.update', $discount),
    'method' => 'PUT',
  ])
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
