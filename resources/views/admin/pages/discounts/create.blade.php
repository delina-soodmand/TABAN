@extends('admin.layouts.master')

@section('title', 'تخفیف جدید')
@section('page_title', 'ثبت تخفیف جدید')
@section('page_subtitle', 'یک قاعدهٔ تخفیف بسازید: رزرو آنلاین، کد کوپن، باشگاه وفاداری یا تخفیف مخصوص یک خدمت')

@push('styles')
  <link rel="stylesheet" href="{{ asset('admin/css/jalali-picker.css') }}">
@endpush

@section('page_actions')
  <a href="{{ route('admin.discounts.index') }}" class="btn btn-taban-soft">بازگشت به فهرست</a>
@endsection

@section('content')
  @include('admin.pages.discounts._form', [
    'discount' => $discount,
    'action' => route('admin.discounts.store'),
    'method' => 'POST',
  ])
@endsection

@push('scripts')
  <script src="{{ asset('admin/js/jalali-picker.js') }}"></script>
@endpush
