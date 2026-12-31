@extends('patient.layouts.auth')

@section('title', 'ورود با شماره موبایل')

@section('content')
  <section class="p-card" aria-labelledby="loginTitle">
    <div class="p-card-header">
      <h1 class="p-card-title" id="loginTitle">ورود به پنل بیماران</h1>
    </div>

    <p class="small text-muted mb-3" style="line-height: 1.9;">
      شماره موبایلی را که در پرونده کلینیک تابان ثبت شده است وارد کنید تا کد تأیید ۶ رقمی برای شما پیامک شود.
      اگر شماره‌تان تغییر کرده، با پذیرش تابان تماس بگیرید.
    </p>

    <form method="POST" action="{{ route('patient.auth.otp.send') }}" novalidate>
      @csrf

      <div class="field">
        <label class="form-label" for="phone">شماره موبایل</label>
        <input type="tel"
               class="form-control @error('phone') is-invalid @enderror"
               id="phone"
               name="phone"
               value="{{ old('phone') }}"
               dir="ltr"
               inputmode="tel"
               autocomplete="tel"
               maxlength="13"
               placeholder="09121234567"
               required
               autofocus>
        @error('phone')
          <div class="form-error">{{ $message }}</div>
        @enderror
        <p class="form-hint">کد تأیید فقط برای شماره‌هایی که در پرونده بیماران تابان ثبت شده باشند ارسال می‌شود.</p>
      </div>

      <button type="submit" class="btn-p btn-p-primary btn-p-block">دریافت کد تأیید</button>
    </form>
  </section>
@endsection
