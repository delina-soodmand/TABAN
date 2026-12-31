@php
  $isEdit = isset($method) && strtoupper((string) $method) !== 'POST';
@endphp

<form method="POST" action="{{ $action }}" class="surface-card">
  @csrf
  @if($isEdit)
    @method($method)
  @endif

  <div class="surface-card-header">
    <h2 class="surface-card-title">محتوای مقاله</h2>
  </div>

  <div class="row g-3">
    <div class="col-12 col-md-8">
      <label for="title" class="form-label small text-muted mb-1">عنوان مقاله (الزامی)</label>
      <input type="text"
             id="title"
             name="title"
             value="{{ old('title', $post->title) }}"
             class="form-control @error('title') is-invalid @enderror"
             maxlength="190"
             required>
      @error('title')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-4">
      <label for="status" class="form-label small text-muted mb-1">وضعیت (الزامی)</label>
      <select id="status" name="status" class="form-select @error('status') is-invalid @enderror" required>
        @foreach($statusLabels as $value => $label)
          <option value="{{ $value }}" @selected(old('status', $post->status ?: 'draft') === $value)>{{ $label }}</option>
        @endforeach
      </select>
      @error('status')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="slug" class="form-label small text-muted mb-1">نامک / Slug (خالی = خودکار از عنوان)</label>
      <input type="text"
             id="slug"
             name="slug"
             value="{{ old('slug', $post->slug) }}"
             class="form-control @error('slug') is-invalid @enderror"
             dir="ltr"
             maxlength="190"
             placeholder="mri-brain-guide">
      @error('slug')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="cover_image_path" class="form-label small text-muted mb-1">مسیر تصویر کاور (اختیاری)</label>
      <input type="text"
             id="cover_image_path"
             name="cover_image_path"
             value="{{ old('cover_image_path', $post->cover_image_path) }}"
             class="form-control @error('cover_image_path') is-invalid @enderror"
             dir="ltr"
             maxlength="255"
             placeholder="frontend/assets/img/blog/cover.jpg">
      @error('cover_image_path')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12">
      <label for="excerpt" class="form-label small text-muted mb-1">خلاصه مقاله (اختیاری)</label>
      <textarea id="excerpt"
                name="excerpt"
                rows="2"
                class="form-control @error('excerpt') is-invalid @enderror"
                maxlength="500">{{ old('excerpt', $post->excerpt) }}</textarea>
      @error('excerpt')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12">
      <label for="body" class="form-label small text-muted mb-1">متن مقاله (الزامی)</label>
      <textarea id="body"
                name="body"
                rows="14"
                class="form-control @error('body') is-invalid @enderror"
                maxlength="60000"
                required>{{ old('body', $post->body) }}</textarea>
      @error('body')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="meta_title" class="form-label small text-muted mb-1">عنوان سئو / متا (اختیاری)</label>
      <input type="text"
             id="meta_title"
             name="meta_title"
             value="{{ old('meta_title', $post->meta_title) }}"
             class="form-control @error('meta_title') is-invalid @enderror"
             maxlength="190">
      @error('meta_title')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>

    <div class="col-12 col-md-6">
      <label for="meta_description" class="form-label small text-muted mb-1">توضیح متا (اختیاری)</label>
      <input type="text"
             id="meta_description"
             name="meta_description"
             value="{{ old('meta_description', $post->meta_description) }}"
             class="form-control @error('meta_description') is-invalid @enderror"
             maxlength="500">
      @error('meta_description')
        <div class="text-danger small mt-1">{{ $message }}</div>
      @enderror
    </div>
  </div>

  <div class="d-flex gap-2 mt-4">
    <button type="submit" class="btn btn-taban-primary">{{ $isEdit ? 'ذخیره تغییرات' : 'ثبت مقاله' }}</button>
    <a href="{{ route('admin.posts.index') }}" class="btn btn-taban-soft">انصراف</a>
  </div>
</form>
