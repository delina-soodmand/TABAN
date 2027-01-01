@extends('admin.layouts.master')

@section('title', 'افزودن پرسنل')
@section('page_title', 'افزودن پرسنل')
@section('page_subtitle', 'ساخت حساب کاربری پرسنلی جدید، تعیین رمز عبور و نقش‌های اولیه')

@section('page_actions')
  <a href="{{ route('admin.staff.index') }}" class="btn btn-taban-soft">بازگشت به فهرست پرسنل</a>
@endsection

@section('content')
  @include('admin.pages.staff._form', [
    'staffMember' => $staffMember,
    'roles' => $roles,
    'memberRoleNames' => $memberRoleNames,
    'canManageRoles' => $canManageRoles,
    'viewerIsAdmin' => isset($viewerIsAdmin) ? (bool) $viewerIsAdmin : false,
    'isEdit' => false,
    'action' => $action,
    'method' => $method,
  ])
@endsection
