@extends('admin.layouts.master')

@section('title', 'قوانین لغو نوبت')
@section('page_title', 'قوانین لغو نوبت')
@section('page_subtitle', 'قوانین لغو و بازگشت وجه (cancellation_policies) — افزودن، ویرایش، حذف و فعال/غیرفعال‌کردن؛ مبلغ «ثابت» در دیتابیس به ریال است و اینجا به تومان نمایش داده می‌شود')

@php
  $staffUser = auth('staff')->user();
  $canManagePolicies = $staffUser && method_exists($staffUser, 'hasPermission') && $staffUser->hasPermission('schedules.manage');
@endphp

@section('page_actions')
  @if($canManagePolicies)
    <a href="#policyCreateCard" class="btn btn-taban-primary">+ قانون لغو جدید</a>
  @endif
@endsection

@section('content')
  @php
    $staff = auth('staff')->user();
    $canManage = $staff && method_exists($staff, 'hasPermission') && $staff->hasPermission('schedules.manage');

    $openEditId = old('form_name') === 'policy_update' ? (int) old('cancellation_policy_id') : 0;
    $oldCreate = old('form_name') === 'policy_create';

    $toToman = static function ($rial): int {
        return (int) round(((float) $rial) / 10);
    };

    $percentLabel = static function ($value): string {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    };
  @endphp

  <div class="surface-card p-0 overflow-hidden mb-3">
    <div class="table-responsive">
      <table class="table taban-table">
        <thead>
          <tr>
            <th>نام قانون</th>
            <th>مهلت لغو رایگان (ساعت)</th>
            <th>نوع بازگشت وجه</th>
            <th>مقدار بازگشت</th>
            <th>نوبت‌های مرتبط</th>
            <th>وضعیت</th>
            <th class="text-end">عملیات</th>
          </tr>
        </thead>
        <tbody>
          @forelse($policies as $policy)
            <tr>
              <td class="fw-semibold">{{ $policy->name }}</td>
              <td>{{ $policy->free_cancellation_before_hours }} ساعت</td>
              <td>{{ $refundTypeLabels[$policy->refund_type] ?? $policy->refund_type }}</td>
              <td>
                @if($policy->refund_type === 'percentage')
                  {{ (float) $policy->refund_value }}٪
                @elseif($policy->refund_type === 'fixed')
                  {{ number_format((int) round(((float) $policy->refund_value) / 10)) }} تومان
                @elseif($policy->refund_type === 'full')
                  بازگشت کامل مبلغ پرداختی
                @else
                  <span class="text-muted">—</span>
                @endif
              </td>
              <td>{{ $policy->appointments_count }}</td>
              <td>
                @if($policy->is_active)
                  <span class="status-pill status-ok">فعال</span>
                @else
                  <span class="status-pill status-neutral">غیرفعال</span>
                @endif
              </td>
              <td class="text-end">
                <form method="POST" action="{{ route('admin.cancellation-policies.toggle', $policy) }}" class="d-inline">
                  @csrf
                  @method('PATCH')
                  <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
                    {{ $policy->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
                  </button>
                </form>
              </td>
            </tr>

            @if($canManage)
              @php
                $isOpen = $openEditId === (int) $policy->id;
                $val = static function (string $key, $default) use ($isOpen) {
                    return $isOpen ? old($key, $default) : $default;
                };

                $defaultPercent = $policy->refund_type === 'percentage' ? $percentLabel($policy->refund_value) : '';
                $defaultToman = $policy->refund_type === 'fixed' ? (string) $toToman($policy->refund_value) : '';
                $defaultType = $policy->refund_type ?: 'full';
              @endphp
              <tr>
                <td colspan="7" class="border-0 pt-0">
                  <details @if($isOpen) open @endif>
                    <summary class="small fw-semibold" style="cursor: pointer;">ویرایش یا حذف قانون «{{ $policy->name }}»</summary>

                    <form method="POST" action="{{ route('admin.cancellation-policies.update', $policy) }}" class="row g-3 mt-2">
                      @csrf
                      @method('PATCH')
                      <input type="hidden" name="form_name" value="policy_update">
                      <input type="hidden" name="cancellation_policy_id" value="{{ $policy->id }}">

                      <div class="col-12 col-md-4">
                        <label for="policy-name-{{ $policy->id }}" class="form-label small text-muted mb-1">نام قانون (الزامی)</label>
                        <input type="text"
                               id="policy-name-{{ $policy->id }}"
                               name="name"
                               value="{{ $val('name', $policy->name) }}"
                               class="form-control @error('name') is-invalid @enderror"
                               maxlength="255"
                               required>
                      </div>

                      <div class="col-6 col-md-2">
                        <label for="policy-hours-{{ $policy->id }}" class="form-label small text-muted mb-1">مهلت لغو رایگان (ساعت)</label>
                        <input type="number"
                               id="policy-hours-{{ $policy->id }}"
                               name="free_cancellation_before_hours"
                               value="{{ $val('free_cancellation_before_hours', (int) $policy->free_cancellation_before_hours) }}"
                               class="form-control @error('free_cancellation_before_hours') is-invalid @enderror"
                               min="0"
                               max="8760"
                               dir="ltr"
                               required>
                      </div>

                      <div class="col-6 col-md-3">
                        <label for="policy-refund-type-{{ $policy->id }}" class="form-label small text-muted mb-1">نوع بازگشت وجه</label>
                        <select id="policy-refund-type-{{ $policy->id }}"
                                name="refund_type"
                                class="form-select @error('refund_type') is-invalid @enderror"
                                required>
                          @foreach($refundTypeLabels as $value => $label)
                            <option value="{{ $value }}" @selected((string) $val('refund_type', $defaultType) === $value)>{{ $label }} ({{ $value }})</option>
                          @endforeach
                        </select>
                      </div>

                      <div class="col-6 col-md-3">
                        <label for="policy-refund-percent-{{ $policy->id }}" class="form-label small text-muted mb-1">درصد بازگشت — برای «درصدی» (۰ تا ۱۰۰)</label>
                        <input type="text"
                               id="policy-refund-percent-{{ $policy->id }}"
                               name="refund_value"
                               value="{{ $val('refund_value', $defaultPercent) }}"
                               class="form-control @error('refund_value') is-invalid @enderror"
                               dir="ltr"
                               inputmode="decimal"
                               placeholder="مثلاً 50">
                      </div>

                      <div class="col-6 col-md-3">
                        <label for="policy-refund-fixed-{{ $policy->id }}" class="form-label small text-muted mb-1">مبلغ ثابت — برای «مبلغ ثابت» (تومان)</label>
                        <input type="text"
                               id="policy-refund-fixed-{{ $policy->id }}"
                               name="refund_value_toman"
                               value="{{ $val('refund_value_toman', $defaultToman) }}"
                               class="form-control @error('refund_value_toman') is-invalid @enderror"
                               dir="ltr"
                               inputmode="numeric"
                               placeholder="مثلاً 200000">
                      </div>

                      <div class="col-6 col-md-2">
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check mt-4 pt-1">
                          <input type="checkbox"
                                 class="form-check-input"
                                 id="policy-active-{{ $policy->id }}"
                                 name="is_active"
                                 value="1"
                                 @checked((string) $val('is_active', $policy->is_active ? '1' : '0') === '1')>
                          <label class="form-check-label small" for="policy-active-{{ $policy->id }}">فعال است</label>
                        </div>
                      </div>

                      <div class="col-12">
                        <div class="form-text mb-2">
                          برای «بازگشت کامل» و «بدون بازگشت وجه» مقدار عددی ذخیره نمی‌شود (صفر). برای «بازگشت درصدی» فقط کادر درصد و برای «بازگشت مبلغ ثابت» فقط کادر مبلغ تومان لازم است.
                        </div>
                        <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ذخیرهٔ تغییرات قانون</button>
                      </div>
                    </form>

                    <form method="POST"
                          action="{{ route('admin.cancellation-policies.destroy', $policy) }}"
                          class="mt-2"
                          onsubmit="return confirm('این قانون لغو برای همیشه حذف شود؟ این کار قابل بازگشت نیست.');">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2 text-danger">حذف قانون لغو</button>
                    </form>
                  </details>
                </td>
              </tr>
            @endif
          @empty
            <tr data-empty-row>
              <td colspan="7" class="text-center text-muted py-5">قانون لغوی ثبت نشده است.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </div>

  @if($canManage)
    <div class="surface-card" id="policyCreateCard">
      <details @if($oldCreate) open @endif>
        <summary class="fw-bold" style="cursor: pointer;">افزودن قانون لغو جدید</summary>

        <form method="POST" action="{{ route('admin.cancellation-policies.store') }}" class="row g-3 mt-2">
          @csrf
          <input type="hidden" name="form_name" value="policy_create">

          <div class="col-12 col-md-4">
            <label for="new-policy-name" class="form-label small text-muted mb-1">نام قانون (الزامی)</label>
            <input type="text"
                   id="new-policy-name"
                   name="name"
                   value="{{ $oldCreate ? old('name') : '' }}"
                   class="form-control @error('name') is-invalid @enderror"
                   maxlength="255"
                   placeholder="مثلاً لغو رایگان تا ۲۴ ساعت قبل از نوبت"
                   required>
            @error('name')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <label for="new-policy-hours" class="form-label small text-muted mb-1">مهلت لغو رایگان (ساعت)</label>
            <input type="number"
                   id="new-policy-hours"
                   name="free_cancellation_before_hours"
                   value="{{ $oldCreate ? old('free_cancellation_before_hours', '24') : '24' }}"
                   class="form-control @error('free_cancellation_before_hours') is-invalid @enderror"
                   min="0"
                   max="8760"
                   dir="ltr"
                   required>
            @error('free_cancellation_before_hours')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-policy-refund-type" class="form-label small text-muted mb-1">نوع بازگشت وجه</label>
            <select id="new-policy-refund-type"
                    name="refund_type"
                    class="form-select @error('refund_type') is-invalid @enderror"
                    required>
              @foreach($refundTypeLabels as $value => $label)
                <option value="{{ $value }}" @selected(($oldCreate ? old('refund_type', 'full') : 'full') === $value)>{{ $label }} ({{ $value }})</option>
              @endforeach
            </select>
            @error('refund_type')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-policy-refund-percent" class="form-label small text-muted mb-1">درصد بازگشت — برای «درصدی» (۰ تا ۱۰۰)</label>
            <input type="text"
                   id="new-policy-refund-percent"
                   name="refund_value"
                   value="{{ $oldCreate ? old('refund_value') : '' }}"
                   class="form-control @error('refund_value') is-invalid @enderror"
                   dir="ltr"
                   inputmode="decimal"
                   placeholder="مثلاً 50">
            @error('refund_value')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-3">
            <label for="new-policy-refund-fixed" class="form-label small text-muted mb-1">مبلغ ثابت — برای «مبلغ ثابت» (تومان)</label>
            <input type="text"
                   id="new-policy-refund-fixed"
                   name="refund_value_toman"
                   value="{{ $oldCreate ? old('refund_value_toman') : '' }}"
                   class="form-control @error('refund_value_toman') is-invalid @enderror"
                   dir="ltr"
                   inputmode="numeric"
                   placeholder="مثلاً 200000">
            @error('refund_value_toman')
              <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
          </div>

          <div class="col-6 col-md-2">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check mt-4 pt-1">
              <input type="checkbox"
                     class="form-check-input"
                     id="new-policy-active"
                     name="is_active"
                     value="1"
                     @checked(! $oldCreate || (string) old('is_active', '1') === '1')>
              <label class="form-check-label small" for="new-policy-active">فعال است</label>
            </div>
          </div>

          <div class="col-12">
            <div class="form-text mb-2">
              برای «بازگشت درصدی» فقط کادر درصد (۰ تا ۱۰۰) و برای «بازگشت مبلغ ثابت» فقط کادر مبلغ تومان را پر کنید؛ مبلغ ثابت هنگام ذخیره به ریال (×۱۰) تبدیل می‌شود.
            </div>
            <button type="submit" class="btn btn-taban-primary">ثبت قانون لغو</button>
            <span class="text-muted small ms-2">قانونی که در نوبتی استفاده شده حذف نمی‌شود؛ به‌جای حذف، غیرفعالش کنید.</span>
          </div>
        </form>
      </details>
    </div>
  @endif
@endsection
