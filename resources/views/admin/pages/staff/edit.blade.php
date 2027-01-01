@extends('admin.layouts.master')

@section('title', 'ویرایش پرسنل')
@section('page_title', 'ویرایش پرسنل')
@section('page_subtitle', $staffMember->name . ' — ویرایش اطلاعات حساب، رمز عبور و نقش‌ها')

@section('page_actions')
  <a href="{{ route('admin.staff.index') }}" class="btn btn-taban-soft">بازگشت به فهرست پرسنل</a>
@endsection

@section('content')
  @php
    $viewerForLock = auth('staff')->user();
    $viewerIsAdmin = isset($viewerIsAdmin)
      ? (bool) $viewerIsAdmin
      : ($viewerForLock && method_exists($viewerForLock, 'hasRole') && $viewerForLock->hasRole('admin'));
    $targetIsAdmin = in_array('admin', is_array($memberRoleNames ?? null) ? $memberRoleNames : [], true);
    $isLockedForViewer = $targetIsAdmin && ! $viewerIsAdmin;
  @endphp

  @if($isLockedForViewer)
    <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-3" role="alert">
      🔒 این حساب دارای نقش مدیر کل (<span dir="ltr">admin</span>) است؛ ویرایش، تغییر رمز عبور و تغییر نقش آن فقط در اختیار مدیر کل است.
    </div>
  @else
    @if((int) $staffMember->id === (int) ($currentStaffId ?? 0))
      <div class="alert alert-info rounded-4 border-0 shadow-sm mb-3" role="alert">
        این حساب کاربری خود شماست: نمی‌توانید آن را غیرفعال کنید یا نقش <span dir="ltr">admin</span> را از آن بردارید.
      </div>
    @endif

    @include('admin.pages.staff._form', [
      'staffMember' => $staffMember,
      'roles' => $roles,
      'memberRoleNames' => $memberRoleNames,
      'canManageRoles' => $canManageRoles,
      'viewerIsAdmin' => $viewerIsAdmin,
      'isEdit' => true,
      'action' => $action,
      'method' => $method,
    ])
  @endif
@endsection
