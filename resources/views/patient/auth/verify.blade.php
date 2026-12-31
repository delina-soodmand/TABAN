@extends('patient.layouts.auth')

@section('title', 'تأیید کد یک‌بارمصرف')

@section('content')
  <section class="p-card" aria-labelledby="verifyTitle">
    <div class="p-card-header">
      <h1 class="p-card-title" id="verifyTitle">کد تأیید را وارد کنید</h1>
    </div>

    <p class="small text-muted mb-3" style="line-height: 1.9;">
      کد تأیید ۶ رقمی به شماره
      <strong dir="ltr">{{ $maskedPhone ?? '—' }}</strong>
      پیامک شد. این کد تا <strong>۲ دقیقه</strong> اعتبار دارد.
    </p>

    <form method="POST" action="{{ route('patient.auth.otp.verify') }}" novalidate>
      @csrf

      <div class="field">
        <label class="form-label" for="code">کد تأیید (۶ رقم)</label>
        <input type="text"
               class="form-control @error('code') is-invalid @enderror"
               id="code"
               name="code"
               value=""
               dir="ltr"
               inputmode="numeric"
               autocomplete="one-time-code"
               maxlength="6"
               placeholder="------"
               required
               autofocus>
        @error('code')
          <div class="form-error">{{ $message }}</div>
        @enderror
      </div>

      <div class="callout {{ ($needsDisambiguation ?? false) ? 'callout-warn' : 'callout-info' }} mb-3">
        <span class="callout-icon" aria-hidden="true">👨‍👩‍👧</span>
        <div>
          <div class="callout-title">اگر این شماره موبایل بین چند پرونده مشترک است</div>
          برای شناسایی پرونده خود، <strong>۴ رقم آخر کد ملی</strong> یا <strong>شماره پرونده (patient_code)</strong> را وارد کنید.
          این اطلاعات فقط با همان شماره تأییدشده تطبیق داده می‌شود.
        </div>
      </div>

      <div class="info-grid">
        <div class="field">
          <label class="form-label" for="national_last4">۴ رقم آخر کد ملی (اختیاری)</label>
          <input type="text"
                 class="form-control @error('national_last4') is-invalid @enderror"
                 id="national_last4"
                 name="national_last4"
                 value="{{ old('national_last4') }}"
                 dir="ltr"
                 inputmode="numeric"
                 maxlength="4"
                 placeholder="مثلاً 1234">
          @error('national_last4')
            <div class="form-error">{{ $message }}</div>
          @enderror
        </div>

        <div class="field">
          <label class="form-label" for="patient_code">شماره پرونده (اختیاری)</label>
          <input type="text"
                 class="form-control @error('patient_code') is-invalid @enderror"
                 id="patient_code"
                 name="patient_code"
                 value="{{ old('patient_code') }}"
                 dir="ltr"
                 maxlength="32"
                 placeholder="مثلاً TB-10427">
          @error('patient_code')
            <div class="form-error">{{ $message }}</div>
          @enderror
        </div>
      </div>

      <button type="submit" class="btn-p btn-p-primary btn-p-block">تأیید و ورود</button>
    </form>

    <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
      <form method="POST" action="{{ route('patient.auth.otp.send') }}" class="flex-grow-1">
        @csrf
        <button type="submit" class="btn-p btn-p-sm btn-p-soft w-100">ارسال مجدد کد به همین شماره</button>
      </form>
      <a href="{{ route('patient.auth.login', ['reset' => 1]) }}" class="btn-p btn-p-sm btn-p-ghost">تغییر شماره موبایل</a>
    </div>
    <p class="form-hint mt-2">هر کد تأیید تا ۲ دقیقه معتبر است و حداکثر ۵ بار می‌توانید آن را امتحان کنید. برای ارسال مجدد، حداقل ۶۰ ثانیه فاصله لازم است.</p>
  </section>
@endsection
