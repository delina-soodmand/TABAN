@extends('admin.layouts.master')

@section('title', 'فرم‌های پیش‌نیاز نوبت')
@section('page_title', 'فرم‌های پیش‌نیاز نوبت')
@section('page_subtitle', 'مدیریت قالب‌های فرم (form_templates) و سوال‌های هر فرم (form_questions) — افزودن، ویرایش، فعال/غیرفعال‌کردن و حذف')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };
    $services = $services ?? collect();
    $categories = $categories ?? collect();
  @endphp

  {{-- Create template --}}
  <div class="surface-card mb-3">
    <details @if($errors->any()) open @endif>
      <summary class="fw-semibold" style="cursor: pointer;">+ افزودن قالب فرم جدید</summary>

      <form method="POST" action="{{ route('admin.forms.store') }}" class="mt-3">
        @csrf

        <div class="row g-3 align-items-end">
          <div class="col-12 col-md-4">
            <label for="new-template-title" class="form-label small text-muted mb-1">عنوان قالب فرم (الزامی)</label>
            <input type="text"
                   id="new-template-title"
                   name="title"
                   value="{{ old('title') }}"
                   class="form-control @error('title') is-invalid @enderror"
                   maxlength="190"
                   placeholder="مثلاً فرم غربالگری ایمنی MRI">
          </div>

          <div class="col-12 col-md-3">
            <label for="new-template-service" class="form-label small text-muted mb-1">خدمت مربوطه (الزامی)</label>
            <select id="new-template-service" name="service_id" class="form-select @error('service_id') is-invalid @enderror">
              <option value="">— انتخاب خدمت —</option>
              @foreach($services as $serviceOption)
                <option value="{{ $serviceOption->id }}" @selected((string) old('service_id') === (string) $serviceOption->id)>
                  {{ $serviceOption->name }}@if($serviceOption->deleted_at !== null) (بایگانی)@elseif(! $serviceOption->is_active) (غیرفعال)@endif
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-12 col-md-3">
            <label for="new-template-category" class="form-label small text-muted mb-1">دستهٔ خدمت (اختیاری)</label>
            <select id="new-template-category" name="service_category_id" class="form-select">
              <option value="">بدون دسته</option>
              @foreach($categories as $categoryOption)
                <option value="{{ $categoryOption->id }}" @selected((string) old('service_category_id') === (string) $categoryOption->id)>
                  {{ $categoryOption->name }}@if(! $categoryOption->is_active) (غیرفعال)@endif
                </option>
              @endforeach
            </select>
          </div>

          <div class="col-6 col-md-1">
            <label for="new-template-version" class="form-label small text-muted mb-1">نسخه</label>
            <input type="number"
                   id="new-template-version"
                   name="version"
                   value="{{ old('version', 1) }}"
                   class="form-control"
                   min="1"
                   max="999"
                   dir="ltr">
          </div>

          <div class="col-6 col-md-1">
            <input type="hidden" name="is_active" value="0">
            <div class="form-check mb-2">
              <input type="checkbox"
                     class="form-check-input"
                     id="new-template-active"
                     name="is_active"
                     value="1"
                     @checked((bool) old('is_active', true))>
              <label class="form-check-label small" for="new-template-active">فعال</label>
            </div>
          </div>
        </div>

        <div class="d-flex gap-2 mt-3">
          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3">ثبت قالب فرم</button>
        </div>
      </form>
    </details>
  </div>

  {{-- Search --}}
  <form method="GET" action="{{ route('admin.forms.index') }}" class="surface-card mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-9">
        <label for="forms-q" class="form-label small text-muted mb-1">جستجو</label>
        <input type="text"
               id="forms-q"
               name="q"
               value="{{ $search }}"
               class="form-control"
               placeholder="عنوان فرم، نام خدمت یا دسته خدمت">
      </div>
      <div class="col-12 col-md-3">
        <button type="submit" class="btn btn-taban-primary w-100">جستجو</button>
      </div>
    </div>
  </form>

  @forelse($templates as $template)
    <div class="surface-card mb-3">
      <div class="surface-card-header">
        <div>
          <h2 class="surface-card-title">{{ $template->title }}</h2>
          <div class="text-muted small">
            خدمت:
            <span class="fw-semibold">{{ $template->service->name ?? '—' }}</span>
            @if($template->service_category)
              — دسته: <span class="fw-semibold">{{ $template->service_category->name }}</span>
            @endif
            — نسخه {{ $template->version }}
            — ثبت: {{ $formatDate($template->created_at, 'Y/m/d') }}
          </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <span class="status-pill status-neutral">{{ $template->form_questions_count }} سوال</span>
          @if($template->is_active)
            <span class="status-pill status-ok">فعال</span>
          @else
            <span class="status-pill status-neutral">غیرفعال</span>
          @endif

          <form method="POST" action="{{ route('admin.forms.toggle', $template) }}">
            @csrf
            @method('PATCH')
            <button type="submit" class="btn btn-taban-soft btn-sm py-1 px-2">
              {{ $template->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}
            </button>
          </form>

          <form method="POST" action="{{ route('admin.forms.destroy', $template) }}">
            @csrf
            @method('DELETE')
            <button type="submit"
                    class="btn btn-taban-soft btn-sm py-1 px-2 text-danger"
                    data-confirm="قالب فرم «{{ $template->title }}» و همهٔ سوال‌هایش حذف شود؟ (اگر پاسخ ثبت‌شده داشته باشد حذف انجام نمی‌شود.)">
              حذف قالب
            </button>
          </form>
        </div>
      </div>

      {{-- Edit template --}}
      <details class="mb-3">
        <summary class="small fw-semibold" style="cursor: pointer;">ویرایش قالب فرم</summary>

        <form method="POST" action="{{ route('admin.forms.update', $template) }}" class="mt-2">
          @csrf
          @method('PATCH')

          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
              <label for="tpl-title-{{ $template->id }}" class="form-label small text-muted mb-1">عنوان قالب فرم (الزامی)</label>
              <input type="text"
                     id="tpl-title-{{ $template->id }}"
                     name="title"
                     value="{{ $template->title }}"
                     class="form-control"
                     maxlength="190"
                     required>
            </div>

            <div class="col-12 col-md-3">
              <label for="tpl-service-{{ $template->id }}" class="form-label small text-muted mb-1">خدمت مربوطه (الزامی)</label>
              <select id="tpl-service-{{ $template->id }}" name="service_id" class="form-select" required>
                @foreach($services as $serviceOption)
                  <option value="{{ $serviceOption->id }}" @selected((int) $template->service_id === (int) $serviceOption->id)>
                    {{ $serviceOption->name }}@if($serviceOption->deleted_at !== null) (بایگانی)@elseif(! $serviceOption->is_active) (غیرفعال)@endif
                  </option>
                @endforeach
              </select>
            </div>

            <div class="col-12 col-md-3">
              <label for="tpl-category-{{ $template->id }}" class="form-label small text-muted mb-1">دستهٔ خدمت (اختیاری)</label>
              <select id="tpl-category-{{ $template->id }}" name="service_category_id" class="form-select">
                <option value="">بدون دسته</option>
                @foreach($categories as $categoryOption)
                  <option value="{{ $categoryOption->id }}" @selected((int) $template->service_category_id === (int) $categoryOption->id)>
                    {{ $categoryOption->name }}@if(! $categoryOption->is_active) (غیرفعال)@endif
                  </option>
                @endforeach
              </select>
            </div>

            <div class="col-6 col-md-1">
              <label for="tpl-version-{{ $template->id }}" class="form-label small text-muted mb-1">نسخه</label>
              <input type="number"
                     id="tpl-version-{{ $template->id }}"
                     name="version"
                     value="{{ $template->version }}"
                     class="form-control"
                     min="1"
                     max="999"
                     dir="ltr">
            </div>

            <div class="col-6 col-md-1">
              <input type="hidden" name="is_active" value="0">
              <div class="form-check mb-2">
                <input type="checkbox"
                       class="form-check-input"
                       id="tpl-active-{{ $template->id }}"
                       name="is_active"
                       value="1"
                       @checked($template->is_active)>
                <label class="form-check-label small" for="tpl-active-{{ $template->id }}">فعال</label>
              </div>
            </div>
          </div>

          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 mt-2">ذخیره قالب</button>
        </form>
      </details>

      {{-- Questions --}}
      @if($template->form_questions->isEmpty())
        <div class="text-muted small mb-3">برای این قالب هنوز سوالی ثبت نشده است.</div>
      @else
        <div class="mb-3">
          @foreach($template->form_questions as $question)
            <div class="border rounded-3 p-2 mb-2">
              <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                  <span class="status-pill status-neutral">{{ $question->sort_order }}</span>
                  <strong>{{ $question->label }}</strong>
                  <small class="text-muted" dir="ltr">({{ $question->key }})</small>
                  <span class="status-pill status-info">{{ $typeLabels[$question->type] ?? $question->type }}</span>
                  @if($question->is_required)
                    <span class="status-pill status-warn">الزامی</span>
                  @else
                    <span class="status-pill status-neutral">اختیاری</span>
                  @endif
                  @if(is_array($question->options) && count($question->options) > 0)
                    <div class="text-muted small mt-1">
                      گزینه‌ها: {{ implode('، ', array_map('strval', $question->options)) }}
                    </div>
                  @endif
                </div>

                <form method="POST" action="{{ route('admin.forms.questions.destroy', $question) }}">
                  @csrf
                  @method('DELETE')
                  <button type="submit"
                          class="btn btn-taban-soft btn-sm py-1 px-2 text-danger"
                          data-confirm="سوال «{{ $question->label }}» حذف شود؟ (اگر پاسخ ثبت‌شده داشته باشد حذف انجام نمی‌شود.)">
                    حذف سوال
                  </button>
                </form>
              </div>

              <details class="mt-2">
                <summary class="small fw-semibold" style="cursor: pointer;">ویرایش این سوال</summary>

                <form method="POST" action="{{ route('admin.forms.questions.update', $question) }}" class="mt-2">
                  @csrf
                  @method('PATCH')

                  <div class="row g-2">
                    <div class="col-12 col-md-3">
                      <label for="q-key-{{ $question->id }}" class="form-label small text-muted mb-1">کلید (key)</label>
                      <input type="text"
                             id="q-key-{{ $question->id }}"
                             name="key"
                             value="{{ $question->key }}"
                             class="form-control"
                             dir="ltr"
                             maxlength="190"
                             required>
                    </div>

                    <div class="col-12 col-md-4">
                      <label for="q-label-{{ $question->id }}" class="form-label small text-muted mb-1">متن سوال</label>
                      <input type="text"
                             id="q-label-{{ $question->id }}"
                             name="label"
                             value="{{ $question->label }}"
                             class="form-control"
                             maxlength="255"
                             required>
                    </div>

                    <div class="col-6 col-md-2">
                      <label for="q-type-{{ $question->id }}" class="form-label small text-muted mb-1">نوع</label>
                      <select id="q-type-{{ $question->id }}" name="type" class="form-select">
                        @foreach($typeLabels as $typeValue => $typeLabel)
                          <option value="{{ $typeValue }}" @selected($question->type === $typeValue)>{{ $typeLabel }}</option>
                        @endforeach
                      </select>
                    </div>

                    <div class="col-6 col-md-1">
                      <label for="q-sort-{{ $question->id }}" class="form-label small text-muted mb-1">ترتیب</label>
                      <input type="number"
                             id="q-sort-{{ $question->id }}"
                             name="sort_order"
                             value="{{ $question->sort_order }}"
                             class="form-control"
                             min="0"
                             max="100000"
                             dir="ltr">
                    </div>

                    <div class="col-12 col-md-2">
                      <input type="hidden" name="is_required" value="0">
                      <div class="form-check mt-4">
                        <input type="checkbox"
                               class="form-check-input"
                               id="q-required-{{ $question->id }}"
                               name="is_required"
                               value="1"
                               @checked($question->is_required)>
                        <label class="form-check-label small" for="q-required-{{ $question->id }}">الزامی</label>
                      </div>
                    </div>

                    <div class="col-12">
                      <label for="q-options-{{ $question->id }}" class="form-label small text-muted mb-1">
                        گزینه‌ها (فقط برای «انتخاب تک‌گزینه‌ای» یا «چندگزینه‌ای» — هر گزینه در یک خط جدا)
                      </label>
                      <textarea id="q-options-{{ $question->id }}"
                                name="options"
                                rows="3"
                                class="form-control"
                                maxlength="4000">{{ implode("\n", is_array($question->options) ? array_map('strval', $question->options) : []) }}</textarea>
                    </div>
                  </div>

                  <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 mt-2">ذخیره سوال</button>
                </form>
              </details>
            </div>
          @endforeach
        </div>
      @endif

      {{-- Add question --}}
      <details>
        <summary class="small fw-semibold" style="cursor: pointer;">+ افزودن سوال جدید به این فرم</summary>

        <form method="POST" action="{{ route('admin.forms.questions.store', $template) }}" class="mt-2">
          @csrf

          <div class="row g-2">
            <div class="col-12 col-md-3">
              <label for="new-q-key-{{ $template->id }}" class="form-label small text-muted mb-1">کلید (key — یکتا در همین فرم)</label>
              <input type="text"
                     id="new-q-key-{{ $template->id }}"
                     name="key"
                     value=""
                     class="form-control"
                     dir="ltr"
                     maxlength="190"
                     placeholder="safety_pregnant"
                     required>
            </div>

            <div class="col-12 col-md-4">
              <label for="new-q-label-{{ $template->id }}" class="form-label small text-muted mb-1">متن سوال</label>
              <input type="text"
                     id="new-q-label-{{ $template->id }}"
                     name="label"
                     value=""
                     class="form-control"
                     maxlength="255"
                     placeholder="آیا باردار هستید یا احتمال بارداری دارید؟"
                     required>
            </div>

            <div class="col-6 col-md-2">
              <label for="new-q-type-{{ $template->id }}" class="form-label small text-muted mb-1">نوع</label>
              <select id="new-q-type-{{ $template->id }}" name="type" class="form-select">
                @foreach($typeLabels as $typeValue => $typeLabel)
                  <option value="{{ $typeValue }}" @selected($typeValue === 'text')>{{ $typeLabel }}</option>
                @endforeach
              </select>
            </div>

            <div class="col-6 col-md-1">
              <label for="new-q-sort-{{ $template->id }}" class="form-label small text-muted mb-1">ترتیب</label>
              <input type="number"
                     id="new-q-sort-{{ $template->id }}"
                     name="sort_order"
                     value=""
                     class="form-control"
                     min="0"
                     max="100000"
                     dir="ltr"
                     placeholder="خودکار">
            </div>

            <div class="col-12 col-md-2">
              <input type="hidden" name="is_required" value="0">
              <div class="form-check mt-4">
                <input type="checkbox"
                       class="form-check-input"
                       id="new-q-required-{{ $template->id }}"
                       name="is_required"
                       value="1">
                <label class="form-check-label small" for="new-q-required-{{ $template->id }}">الزامی</label>
              </div>
            </div>

            <div class="col-12">
              <label for="new-q-options-{{ $template->id }}" class="form-label small text-muted mb-1">
                گزینه‌ها (فقط برای «انتخاب تک‌گزینه‌ای» یا «چندگزینه‌ای» — هر گزینه در یک خط جدا)
              </label>
              <textarea id="new-q-options-{{ $template->id }}"
                        name="options"
                        rows="2"
                        class="form-control"
                        maxlength="4000"
                        placeholder="بله&#10;خیر&#10;نمی‌دانم"></textarea>
            </div>
          </div>

          <button type="submit" class="btn btn-taban-primary btn-sm py-1 px-3 mt-2">افزودن سوال</button>
        </form>
      </details>
    </div>
  @empty
    <div class="surface-card text-center text-muted py-5">
      هنوز فرم پیش‌نیازی ثبت نشده است.
    </div>
  @endforelse

  @if(method_exists($templates, 'links'))
    <div class="d-flex justify-content-center">
      {{ $templates->withQueryString()->links() }}
    </div>
  @endif
@endsection
