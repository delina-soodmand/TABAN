@extends('admin.layouts.master')

@section('title', 'مقاله جدید')
@section('page_title', 'مقاله جدید وبلاگ')
@section('page_subtitle', 'مقالهٔ تازه برای سایت عمومی تابان')

@section('page_actions')
  <a href="{{ route('admin.posts.index') }}" class="btn btn-taban-soft">بازگشت به فهرست مقالات</a>
@endsection

@section('content')
  @include('admin.pages.posts._form', [
    'post' => $post,
    'statusLabels' => $statusLabels,
    'action' => route('admin.posts.store'),
    'method' => 'POST',
  ])
@endsection
