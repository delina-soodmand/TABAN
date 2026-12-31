@extends('admin.layouts.master')

@section('title', 'فرم‌های پیش‌نیاز نوبت')
@section('page_title', 'فرم‌های پیش‌نیاز نوبت')
@section('page_subtitle', 'قالب‌های فرم (form_templates) و سوال‌های هر فرم (form_questions) — نمایش خواندنی')

@section('content')
  @php
    $formatDate = function ($value, string $format = 'Y/m/d H:i') {
      if (! $value) {
        return '—';
      }

      return function_exists('verta') ? verta($value)->format($format) : $value->format($format);
    };
  @endphp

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
        <div class="d-flex gap-2">
          <span class="status-pill status-neutral">{{ $template->form_questions_count }} سوال</span>
          @if($template->is_active)
            <span class="status-pill status-ok">فعال</span>
          @else
            <span class="status-pill status-neutral">غیرفعال</span>
          @endif
        </div>
      </div>

      @if($template->form_questions->isEmpty())
        <div class="text-muted small">برای این قالب هنوز سوالی ثبت نشده است.</div>
      @else
        <div class="table-responsive">
          <table class="table taban-table mb-0">
            <thead>
              <tr>
                <th>ترتیب</th>
                <th>کلید</th>
                <th>برچسب سوال</th>
                <th>نوع</th>
                <th>الزامی</th>
                <th>گزینه‌ها</th>
              </tr>
            </thead>
            <tbody>
              @foreach($template->form_questions as $question)
                <tr>
                  <td>{{ $question->sort_order }}</td>
                  <td dir="ltr"><small>{{ $question->key }}</small></td>
                  <td>{{ $question->label }}</td>
                  <td>{{ $typeLabels[$question->type] ?? $question->type }}</td>
                  <td>
                    @if($question->is_required)
                      <span class="status-pill status-warn">الزامی</span>
                    @else
                      <span class="text-muted small">اختیاری</span>
                    @endif
                  </td>
                  <td>
                    @if(is_array($question->options) && count($question->options) > 0)
                      <small>{{ implode('، ', array_map('strval', $question->options)) }}</small>
                    @else
                      <span class="text-muted small">—</span>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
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
