@extends('admin.layouts.master')

@section('title', 'شعبه‌ها')
@section('page_title', 'شعبه‌ها')
@section('page_subtitle', 'شعبه‌های کلینیک (clinic_branches)، دستگاه‌ها و نوبت‌های هر شعبه — افزودن، ویرایش، حذف و فعال/غیرفعال‌کردن')

@php
  $staffUser = auth('staff')->user();
  $canManageBranches = $staffUser && method_exists($staffUser, 'hasPermission') && $staffUser->hasPermission('branches.manage');
@endphp

@section('page_actions')
  @if($canManageBranches)
    <a href="#branchCreateCard" class="btn btn-taban-primary">+ شعبهٔ جدید</a>
  @endif
@endsection

@section('content')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('branches.manage');

    $openEditId = old('form_name') === 'branch_update' ? (int) old('branch_id') : 0;
    $oldCreate = old('form_name') === 'branch_create';
  @endphp

  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام شعبه</th>
            <th>کد</th>
            <th>تلفن</th>
            <th>نشانی</th>
            <th>دستگاه</th>
            <th>نوبت</th>
            <th>ساعات کاری</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($branches as $branch)
            <tr>
              <td class="fw-semibold">{{ $branch->name }}</td>
              <td dir="ltr"><span class="status-pill status-neutral">{{ $branch->code }}</span></td>
              <td dir="ltr">{{ $branch->phone ?: '—' }}</td>
              <td>{{ $branch->address ?: '—' }}</td>
              <td>{{ $branch->devices_count }}</td>
              <td>{{ $branch->appointments_count }}</td>
              <td>{{ $branch->working_hours_count }}</td>
              <td>
                @if($branch->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end">
                <form method="POST" action="{{ route('admin.branches.toggle', $branch) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $branch->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>

            @if($canManage)
              @php
                $isOpen = $openEditId === (int) $branch->id;
                $val = static function (string $key, $default) use ($isOpen) {
                    return $isOpen ? old($key, $default) : $default;
                };
              @endphp
              <tr>
                <td colspan="9" class="border-0 pt-0">
                  <details @if($isOpen) open @endif>
                    <summary class="small fw-semibold" style="cursor: pointer;">ویرایش یا حذف شعبهٔ «{{ $branch->name }}»</summary>

                    <form method="POST" action="{{ route('admin.branches.update', $branch) }}" class="row g-3 mt-2">
                      @csrf
                      @method('PATCH')
                      <input type="hidden" name="form_name" value="branch_update">
                      <input type="hidden" name="branch_id" value="{{ $branch->id }}">

                      <div class="col-12 col-md-4">
                        <label for="branch-name-{{ $branch->id }}" class="form-label small text-muted mb-1">نام شعبه (الزامی)</label>
                        <input type="text"
                               id="branch-name-{{ $branch->id }}"
                               name="name"
                               value="{{ $val('name', $branch->name) }}"
                               class="form-control @error('name') is-invalid @enderror"
                               maxlength="255"
                               required>
                      </div>

                      <div class="col-6 col-md-3">
                        <label for="branch-code-{{ $branch->id }}" class="form-label small text-muted mb-1">کد شعبه (یکتا، الزامی)</label>
                        <input type="text"
                               id="branch-code-{{ $branch->id }}"
                               name="code"
                               value="{{ $val('code', $branch->code) }}"
                               class="form-control @error('code') is-invalid @enderror"
                               dir="ltr"
                               maxlength="100"
                               required>
                      </div>

                      <div class="col-6 col-md-3">
                        <label for="branch-phone-{{ $branch->id }}" class="form-label small text-muted mb-1">تلفن (اختیاری)</label>
                        <input type="text"
                               id="branch-phone-{{ $branch->id }}"
                               name="phone"
                               value="{{ $val('phone', $branch->phone) }}"
                               class="form-control @error('phone') is-invalid @enderror"
                               dir="ltr"
                               maxlength="20"
                               placeholder="01133032510">
                      </div>

                      <div class="col-6 col-md-2">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check mt-4 pt-1">
                          <input type="checkbox"
                                 class="form-check-input"
                                 id="branch-active-{{ $branch->id }}"
                                 name="is_active"
                                 value="1"
                                 @checked((string) $val('is_active', $branch->is_active ? '1' : '0') === '1')>
                          <label class="form-check-label small" for="branch-active-{{ $branch->id }}">شعبه فعال است</label>
                        </div>
                      </div>

                      <div class="col-12">
                        <label for="branch-address-{{ $branch->id }}" class="form-label small text-muted mb-1">نشانی (اختیاری)</label>
                        <textarea id="branch-address-{{ $branch->id }}"
                                  name="address"
                                  rows="2"
                                  class="form-control @error('address') is-invalid @enderror"
                                  maxlength="2000">{{ $val('address', $branch->address) }}</textarea>
                      </div>

                      <div class="col-12 d-flex flex-wrap gap-2 align-items-center">
                        <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ذخیرهٔ تغییرات شعبه</button>
                      </div>
                    </form>

                    <form method="POST"
                          action="{{ route('admin.branches.destroy', $branch) }}"
                          class="mt-2"
                          onsubmit="return confirm('این شعبه برای همیشه حذف شود؟ این کار قابل بازگشت نیست.');">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف شعبه</button>
                    </form>
                  </details>
                </td>
              </tr>
            @endif
          @empty
            <tr data-empty-row>
              <td colspan="9" class="text-center text-muted py-5">شعبه‌ای ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  @if($canManage)
    <div class="surface-card" id="branchCreateCard">
      <details @if($oldCreate) open @endif>
        <summary class="fw-bold" style="cursor: pointer;">افزودن شعبهٔ جدید</summary>

        <form method="POST" action="{{ route('admin.branches.store') }}" class="row g-3 mt-2">
          @csrf
          <input type="hidden" name="form_name" value="branch_create">

          <div class="col-12 col-md-4">
            <label for="new-branch-name" class="form-label small text-muted mb-1">نام شعبه (الزامی)</label>
            <input type="text"
                   id="new-branch-name"
                   name="name"
                   value="{{ $oldCreate ? old('name') : '' }}"
                   class="form-control @error('name') is-invalid @enderror"
                   maxlength="255"
                   placeholder="مثلاً مرکز تصویربرداری تابان (ساری)"
                   required>
            @error('name')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-branch-code" class="form-label small text-muted mb-1">کد شعبه (یکتا، الزامی)</label>
            <input type="text"
                   id="new-branch-code"
                   name="code"
                   value="{{ $oldCreate ? old('code') : '' }}"
                   class="form-control @error('code') is-invalid @enderror"
                   dir="ltr"
                   maxlength="100"
                   placeholder="TABAN-SARI"
                   required>
            @error('code')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-branch-phone" class="form-label small text-muted mb-1">تلفن (اختیاری)</label>
            <input type="text"
                   id="new-branch-phone"
                   name="phone"
                   value="{{ $oldCreate ? old('phone') : '' }}"
                   class="form-control @error('phone') is-invalid @enderror"
                   dir="ltr"
                   maxlength="20"
                   placeholder="01133032510">
            @error('phone')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
            <div class="form-text">ارقام فارسی/عربی خودکار به لاتین تبدیل و فاصله/خط تیره حذف می‌شود.</div>
          </div>

          <div class="col-6 col-md-2">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check mt-4 pt-1">
              <input type="checkbox"
                     class="form-check-input"
                     id="new-branch-active"
                     name="is_active"
                     value="1"
                     @checked(! $oldCreate || (string) old('is_active', '1') === '1')>
              <label class="form-check-label small" for="new-branch-active">شعبه فعال است</label>
            </div>
          </div>

          <div class="col-12">
            <label for="new-branch-address" class="form-label small text-muted mb-1">نشانی (اختیاری)</label>
            <textarea id="new-branch-address"
                      name="address"
                      rows="2"
                      class="form-control @error('address') is-invalid @enderror"
                      maxlength="2000">{{ $oldCreate ? old('address') : '' }}</textarea>
            @error('address')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-12">
            <button type="submit" class="btn btn-taban-primary">ثبت شعبه</button>
            <span class="text-muted small ms-2">حذف شعبه‌ای که نوبت، دستگاه یا ساعت کاری دارد مجاز نیست؛ به‌جای حذف، غیرفعالش کنید.</span>
          </div>
        </form>
      </details>
    </div>
  @endif
@endsection
