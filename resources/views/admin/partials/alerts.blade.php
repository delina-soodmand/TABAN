@if(session('success'))
  <div class="alert alert-success rounded-4 border-0 shadow-sm mb-3" role="alert">
    {{ session('success') }}
  </div>
@endif

@if(session('error'))
  <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-3" role="alert">
    {{ session('error') }}
  </div>
@endif

@if(session('warning'))
  <div class="alert alert-warning rounded-4 border-0 shadow-sm mb-3" role="alert">
    {{ session('warning') }}
  </div>
@endif

@if($errors->any())
  <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-3" role="alert">
    <div class="fw-bold mb-1">لطفاً خطاهای زیر را بررسی کنید:</div>
    <ul class="mb-0 pe-3">
      @foreach($errors->all() as $error)
        <li>{{ $error }}</li>
      @endforeach
    </ul>
  </div>
@endif
