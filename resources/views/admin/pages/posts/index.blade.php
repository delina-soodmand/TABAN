@extends('admin.layouts.master')

@section('title', 'مقالات وبلاگ')
@section('page_title', 'مقالات وبلاگ')
@section('page_subtitle', 'مدیریت مقالات سایت عمومی (blog_posts) — پیش‌نویس، انتشار و بایگانی')

@section('page_actions')
  <a href="{{ route('admin.posts.create') }}" class="btn btn-taban-primary">+ مقاله جدید</a>
@endsection

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };

    $statusClasses = [
      'draft' => 'status-neutral',
      'published' => 'status-ok',
      'archived' => 'status-warn',
    ];
  @endphp

  <div class="filter-pills mb-3">
    <a href="{{ route('admin.posts.index') }}" class="filter-pill {{ $status === '' ? 'active' : '' }}">همه</a>
    @foreach($statusLabels as $value => $label)
      <a href="{{ route('admin.posts.index', ['status' => $value]) }}"
         class="filter-pill {{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
  </div>

  <form method="GET" action="{{ route('admin.posts.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="posts-q" class="form-label small text-muted mb-1">جستجو</label>
        <input type="text" id="posts-q" name="q" value="{{ $search }}" class="form-control" placeholder="عنوان، نامک (slug) یا خلاصه">
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
      </div>
    </div>
  </form>

  <div class="surface-card p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>عنوان</th>
            <th>نویسنده</th>
            <th>وضعیت</th>
            <th>تاریخ انتشار</th>
            <th>تاریخ ایجاد</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($posts as $post)
            <tr>
              <td>
                <div class="fw-semibold">{{ $post->title }}</div>
                <small class="text-muted" dir="ltr">{{ $post->slug }}</small>
              </td>
              <td>{{ $post->author_staff_user->name ?? '—' }}</td>
              <td>
                <span class="status-pill {{ $statusClasses[$post->status] ?? 'status-neutral' }}">
                  {{ $statusLabels[$post->status] ?? $post->status }}
                </span>
              </td>
              <td>{{ $formatDate($post->published_at, 'Y/m/d H:i') }}</td>
              <td>{{ $formatDate($post->created_at, 'Y/m/d') }}</td>
              <td class="text-end text-nowrap">
                <a href="{{ route('admin.posts.edit', $post) }}" class="btn btn-taban-soft btn-sm py-1 px-2">ویرایش</a>
                <form method="POST" action="{{ route('admin.posts.toggle-publish', $post) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $post->status === 'published' ? 'برداشتن از انتشار' : 'انتشار' }}
                  </button>
                </form>
              </td>
            </tr>
          @empty
            <tr data-empty-row>
              <td colspan="6" class="text-center text-muted py-5">مقاله‌ای با این فیلتر پیدا نشد.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>

    @if(method_exists($posts, 'links'))
      <div class="p-3 border-top d-flex justify-content-center">
        {{ $posts->withQueryString()->links() }}
      </div>
    @endif
  </div>
@endsection
