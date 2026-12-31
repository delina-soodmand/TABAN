@if(session('success'))
  <div class="p-alert p-alert-success" role="status">
    <span>✅ {{ session('success') }}</span>
    <button type="button" class="p-alert-close" data-alert-close aria-label="بستن پیام">×</button>
  </div>
@endif

@if(session('error'))
  <div class="p-alert p-alert-error" role="alert">
    <span>⚠️ {{ session('error') }}</span>
    <button type="button" class="p-alert-close" data-alert-close aria-label="بستن پیام">×</button>
  </div>
@endif

@if(session('warning'))
  <div class="p-alert p-alert-warning" role="alert">
    <span>🔔 {{ session('warning') }}</span>
    <button type="button" class="p-alert-close" data-alert-close aria-label="بستن پیام">×</button>
  </div>
@endif

@if(session('info'))
  <div class="p-alert p-alert-info" role="status">
    <span>ℹ️ {{ session('info') }}</span>
    <button type="button" class="p-alert-close" data-alert-close aria-label="بستن پیام">×</button>
  </div>
@endif

@if($errors->any())
  <div class="p-alert p-alert-error" role="alert">
    <div>
      <strong>لطفاً موارد زیر را بررسی کنید:</strong>
      <ul>
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
    <button type="button" class="p-alert-close" data-alert-close aria-label="بستن پیام">×</button>
  </div>
@endif
