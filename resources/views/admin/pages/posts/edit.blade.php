@extends('admin.layouts.master')

@section('title', 'ویرایش مقاله')
@section('page_title', 'ویرایش مقاله')
@section('page_subtitle', $post->title)

@section('page_actions')
  <a href="{{ route('admin.posts.index') }}" class="btn btn-taban-soft">بازگشت به فهرست مقالات</a>
@endsection

@section('content')
  @include('admin.pages.posts._form', [
    'post' => $post,
    'statusLabels' => $statusLabels,
    'action' => route('admin.posts.update', $post),
    'method' => 'PATCH',
  ])
@endsection
