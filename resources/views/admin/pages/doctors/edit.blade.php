@extends('admin.layouts.master')

@section('title', 'ویرایش پزشک')
@section('page_title', 'ویرایش پزشک')
@section('page_subtitle', ($staffUser->name ?? 'پزشک') . ' — ویرایش پروفایل پزشک و اطلاعات حساب پرسنلی متصل')

@section('page_actions')
  <a href="{{ route('admin.doctors.index') }}" class="btn btn-taban-soft">بازگشت به فهرست پزشکان</a>
@endsection

@section('content')
  <form method="POST" action="{{ route('admin.doctors.update', $doctorProfile) }}" class="surface-card" novalidate>
    @csrf
    @method('PATCH')

    <div class="surface-card-header">
      <h2 class="surface-card-title">اطلاعات حساب پرسنلی متصل</h2>
    </div>

    <div class="row g-3">
      <div class="col-12 col-md-4">
        <label for="name" class="form-label small text-muted mb-1">نام و نام خانوادگی (الزامی)</label>
        <input type="text"
               id="name"
               name="name"
               value="{{ old('name', $staffUser->name) }}"
               class="form-control @error('name') is-invalid @enderror"
               maxlength="190">
        @error('name')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="phone" class="form-label small text-muted mb-1">شماره موبایل (الزامی — ورود به پنل با همین شماره)</label>
        <input type="text"
               id="phone"
               name="phone"
               value="{{ old('phone', $staffUser->phone) }}"
               class="form-control @error('phone') is-invalid @enderror"
               dir="ltr"
               maxlength="20"
               inputmode="tel"
               placeholder="09xxxxxxxxx">
        @error('phone')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>

      <div class="col-12 col-md-4">
        <label for="email" class="form-label small text-muted mb-1">ایمیل (اختیاری)</label>
        <input type="email"
               id="email"
               name="email"
               value="{{ old('email', $staffUser->email) }}"
               class="form-control @error('email') is-invalid @enderror"
               dir="ltr"
               maxlength="190">
        @error('email')
          <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
      </div>
    </div>

    <div class="text-muted mt-2" style="font-size: 11.5px;">
      این سه فیلد روی حساب کاربری پرسنلی (staff_users) متصل به این پزشک ذخیره می‌شوند. برای تغییر رمز عبور یا نقش‌ها از صفحهٔ «پرسنل، نقش‌ها و مجوزها» استفاده کنید.
    </div>

    <div class="surface-card-header pt-4">
      <h2 class="surface-card-title">اطلاعات پروفایل پزشک</h2>
    </div>

    @include('admin.pages.doctors._profile_fields', ['doctorProfile' => $doctorProfile])

    <div class="d-flex flex-wrap gap-2 mt-4">
      <button type="submit" class="btn btn-taban-primary">ذخیره تغییرات</button>
      <a href="{{ route('admin.doctors.index') }}" class="btn btn-taban-soft">انصراف</a>
    </div>
  </form>
@endsection
