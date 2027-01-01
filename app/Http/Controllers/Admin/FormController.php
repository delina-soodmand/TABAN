<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\AppointmentFormAnswer;
use App\Models\FormQuestion;
use App\Models\FormTemplate;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pre-appointment forms (form_templates + form_questions) — full CRUD.
 *
 * form_templates: service_id (required FK, cascade), service_category_id
 * (nullable FK added in 2026_01_02_000002), title, version, is_active.
 * form_questions: form_template_id, key (unique per template), label,
 * type enum(text|textarea|number|date|boolean|select|multiselect),
 * options (JSON array) — posted as newline-separated text and parsed into a
 * clean JSON array —, is_required, sort_order.
 *
 * Delete guards:
 *   - a question with appointment_form_answers rows cannot be deleted
 *     (appointment_form_answers.form_question_id is restrictOnDelete);
 *   - a template whose questions have answers cannot be deleted either.
 *
 * Eager-load closures are intentionally UNTYPED (`static fn ($q) => ...`) —
 * the Laravel 13 eager-load fix is preserved.
 */
class FormController extends Controller
{
    use InteractsWithAdminPanel;

    /** Matches the form_questions.type enum in the 2026_01_01_000011 migration. */
    private const TYPE_LABELS = [
        'text' => 'متن کوتاه',
        'textarea' => 'متن بلند',
        'number' => 'عدد',
        'date' => 'تاریخ',
        'boolean' => 'بله / خیر',
        'select' => 'انتخاب تک‌گزینه‌ای',
        'multiselect' => 'انتخاب چندگزینه‌ای',
    ];

    /** Question types that require an options list. */
    private const OPTION_TYPES = ['select', 'multiselect'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $query = FormTemplate::query()
            ->with([
                'service' => static fn ($q) => $q->withTrashed(),
                'service_category',
                'form_questions' => static fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            ])
            ->withCount('form_questions');

        if ($search !== '') {
            $normalized = PersianDigits::toLatin($search);
            $like = '%' . $normalized . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhereHas('service', function (EloquentBuilder $sq) use ($like): void {
                        $sq->withTrashed()->where('name', 'like', $like);
                    })
                    ->orWhereHas('service_category', function (EloquentBuilder $cq) use ($like): void {
                        $cq->where('name', 'like', $like);
                    });
            });
        }

        $templates = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $services = Service::withTrashed()
            ->orderBy('name')
            ->get(['id', 'name', 'service_category_id', 'is_active', 'deleted_at']);

        $categories = ServiceCategory::query()
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        return view('admin.pages.forms.index', array_merge([
            'templates' => $templates,
            'search' => $search,
            'services' => $services,
            'categories' => $categories,
            'typeLabels' => self::TYPE_LABELS,
        ], $this->adminLayoutData()));
    }

    /**
     * POST /admin/forms
     */
    public function store(Request $request): RedirectResponse
    {
        $this->normalizeTemplateInput($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'version' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->templateValidationMessages());

        $template = FormTemplate::query()->create([
            'title' => (string) $validated['title'],
            'service_id' => (int) $validated['service_id'],
            'service_category_id' => $validated['service_category_id'] ?? null,
            'version' => (int) ($validated['version'] ?? 1),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        $this->writeAuditLog(
            $request,
            'form_template.created',
            $template,
            null,
            [],
            [
                'form_template_id' => (int) $template->id,
                'title' => $template->title,
                'service_id' => (int) $template->service_id,
                'service_category_id' => $template->service_category_id,
                'version' => (int) $template->version,
                'is_active' => (bool) $template->is_active,
            ],
        );

        return redirect()
            ->route('admin.forms.index')
            ->with('success', 'قالب فرم «' . $template->title . '» ساخته شد.');
    }

    /**
     * PATCH /admin/forms/{formTemplate}
     */
    public function update(Request $request, FormTemplate $formTemplate): RedirectResponse
    {
        $this->normalizeTemplateInput($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'version' => ['nullable', 'integer', 'min:1', 'max:999'],
            'is_active' => ['nullable', 'boolean'],
        ], $this->templateValidationMessages());

        $old = [
            'title' => $formTemplate->title,
            'service_id' => (int) $formTemplate->service_id,
            'service_category_id' => $formTemplate->service_category_id,
            'version' => (int) $formTemplate->version,
            'is_active' => (bool) $formTemplate->is_active,
        ];

        $formTemplate->title = (string) $validated['title'];
        $formTemplate->service_id = (int) $validated['service_id'];

        if (array_key_exists('service_category_id', $validated)) {
            $formTemplate->service_category_id = $validated['service_category_id'] === null
                ? null
                : (int) $validated['service_category_id'];
        }

        if (array_key_exists('version', $validated) && $validated['version'] !== null) {
            $formTemplate->version = (int) $validated['version'];
        }

        if (array_key_exists('is_active', $validated)) {
            $formTemplate->is_active = (bool) $validated['is_active'];
        }

        $formTemplate->save();

        $this->writeAuditLog(
            $request,
            'form_template.updated',
            $formTemplate,
            null,
            $old,
            [
                'form_template_id' => (int) $formTemplate->id,
                'title' => $formTemplate->title,
                'service_id' => (int) $formTemplate->service_id,
                'service_category_id' => $formTemplate->service_category_id,
                'version' => (int) $formTemplate->version,
                'is_active' => (bool) $formTemplate->is_active,
            ],
        );

        return redirect()
            ->route('admin.forms.index')
            ->with('success', 'قالب فرم «' . $formTemplate->title . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/forms/{formTemplate}/toggle
     */
    public function toggle(Request $request, FormTemplate $formTemplate): RedirectResponse
    {
        $old = (bool) $formTemplate->is_active;
        $formTemplate->is_active = ! $old;
        $formTemplate->save();

        $this->writeAuditLog(
            $request,
            'form_template.toggled',
            $formTemplate,
            null,
            ['is_active' => $old],
            ['form_template_id' => (int) $formTemplate->id, 'is_active' => (bool) $formTemplate->is_active],
        );

        return back()->with('success', $formTemplate->is_active
            ? 'قالب فرم «' . $formTemplate->title . '» فعال شد.'
            : 'قالب فرم «' . $formTemplate->title . '» غیرفعال شد.');
    }

    /**
     * DELETE /admin/forms/{formTemplate}
     * Blocked when any of its questions already has appointment_form_answers.
     */
    public function destroy(Request $request, FormTemplate $formTemplate): RedirectResponse
    {
        $questionIds = $formTemplate->form_questions()->pluck('id')->all();

        $answersCount = $questionIds === []
            ? 0
            : AppointmentFormAnswer::query()->whereIn('form_question_id', $questionIds)->count();

        if ($answersCount > 0) {
            return back()->with('error',
                'قالب فرم «' . $formTemplate->title . '» ' . $answersCount . ' پاسخ ثبت‌شده در نوبت‌ها دارد و قابل حذف نیست. '
                . 'برای کنار گذاشتن آن، قالب فرم را غیرفعال کنید.'
            );
        }

        $snapshot = [
            'form_template_id' => (int) $formTemplate->id,
            'title' => $formTemplate->title,
            'service_id' => (int) $formTemplate->service_id,
            'service_category_id' => $formTemplate->service_category_id,
            'version' => (int) $formTemplate->version,
            'is_active' => (bool) $formTemplate->is_active,
            'questions_count' => count($questionIds),
        ];

        // form_questions.form_template_id is cascadeOnDelete (and no answers exist by the guard above).
        $formTemplate->delete();

        $this->writeAuditLog($request, 'form_template.deleted', $formTemplate, null, $snapshot, []);

        return back()->with('success', 'قالب فرم «' . $snapshot['title'] . '» و سوال‌هایش حذف شد.');
    }

    /**
     * POST /admin/forms/{formTemplate}/questions
     */
    public function storeQuestion(Request $request, FormTemplate $formTemplate): RedirectResponse
    {
        $payload = $this->validatedQuestion($request, $formTemplate);

        $question = FormQuestion::query()->create([
            'form_template_id' => (int) $formTemplate->id,
            'key' => $payload['key'],
            'label' => $payload['label'],
            'type' => $payload['type'],
            'options' => $payload['options'],
            'is_required' => $payload['is_required'],
            'sort_order' => $payload['sort_order'],
        ]);

        $this->writeAuditLog(
            $request,
            'form_question.created',
            $question,
            null,
            [],
            [
                'form_question_id' => (int) $question->id,
                'form_template_id' => (int) $formTemplate->id,
                'key' => $question->key,
                'label' => $question->label,
                'type' => $question->type,
                'options' => $question->options,
                'is_required' => (bool) $question->is_required,
                'sort_order' => (int) $question->sort_order,
            ],
        );

        return back()->with('success', 'سوال «' . $question->label . '» به فرم «' . $formTemplate->title . '» اضافه شد.');
    }

    /**
     * PATCH /admin/forms/questions/{formQuestion}
     */
    public function updateQuestion(Request $request, FormQuestion $formQuestion): RedirectResponse
    {
        $template = $formQuestion->form_template;

        if ($template === null) {
            return back()->with('error', 'قالب فرم این سوال پیدا نشد؛ صفحه را دوباره باز کنید.');
        }

        $payload = $this->validatedQuestion($request, $template, $formQuestion);

        $old = [
            'key' => $formQuestion->key,
            'label' => $formQuestion->label,
            'type' => $formQuestion->type,
            'options' => $formQuestion->options,
            'is_required' => (bool) $formQuestion->is_required,
            'sort_order' => (int) $formQuestion->sort_order,
        ];

        $formQuestion->key = $payload['key'];
        $formQuestion->label = $payload['label'];
        $formQuestion->type = $payload['type'];
        $formQuestion->options = $payload['options'];
        $formQuestion->is_required = $payload['is_required'];
        $formQuestion->sort_order = $payload['sort_order'];
        $formQuestion->save();

        $this->writeAuditLog(
            $request,
            'form_question.updated',
            $formQuestion,
            null,
            $old,
            [
                'form_question_id' => (int) $formQuestion->id,
                'form_template_id' => (int) $formQuestion->form_template_id,
                'key' => $formQuestion->key,
                'label' => $formQuestion->label,
                'type' => $formQuestion->type,
                'options' => $formQuestion->options,
                'is_required' => (bool) $formQuestion->is_required,
                'sort_order' => (int) $formQuestion->sort_order,
            ],
        );

        return back()->with('success', 'سوال «' . $formQuestion->label . '» به‌روزرسانی شد.');
    }

    /**
     * DELETE /admin/forms/questions/{formQuestion}
     * Blocked when appointment_form_answers already reference the question.
     */
    public function destroyQuestion(Request $request, FormQuestion $formQuestion): RedirectResponse
    {
        $answersCount = $formQuestion->appointment_form_answers()->count();

        if ($answersCount > 0) {
            return back()->with('error',
                'سوال «' . $formQuestion->label . '» ' . $answersCount . ' پاسخ ثبت‌شده در نوبت‌ها دارد و قابل حذف نیست.'
            );
        }

        $templateTitle = $formQuestion->form_template->title ?? '—';

        $snapshot = [
            'form_question_id' => (int) $formQuestion->id,
            'form_template_id' => (int) $formQuestion->form_template_id,
            'key' => $formQuestion->key,
            'label' => $formQuestion->label,
            'type' => $formQuestion->type,
            'options' => $formQuestion->options,
            'is_required' => (bool) $formQuestion->is_required,
            'sort_order' => (int) $formQuestion->sort_order,
        ];

        $formQuestion->delete();

        $this->writeAuditLog($request, 'form_question.deleted', $formQuestion, null, $snapshot, []);

        return back()->with('success', 'سوال «' . $snapshot['label'] . '» از فرم «' . $templateTitle . '» حذف شد.');
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    private function normalizeTemplateInput(Request $request): void
    {
        $request->merge([
            'title' => trim((string) $request->input('title', '')),
        ]);

        foreach (['service_id', 'service_category_id', 'version'] as $numericKey) {
            if (! $request->has($numericKey)) {
                continue;
            }

            $converted = trim(PersianDigits::toLatin((string) $request->input($numericKey)));
            $request->merge([$numericKey => $converted === '' ? null : $converted]);
        }
    }

    /**
     * Validate a question payload and return the normalised columns
     * (options parsed from newline-separated text into a JSON-ready array).
     *
     * @return array{key: string, label: string, type: string, options: array<int, string>|null, is_required: bool, sort_order: int}
     */
    private function validatedQuestion(Request $request, FormTemplate $template, ?FormQuestion $question = null): array
    {
        $key = strtolower(trim(PersianDigits::toLatin((string) $request->input('key', ''))));
        $label = trim((string) $request->input('label', ''));
        $type = trim(PersianDigits::toLatin((string) $request->input('type', 'text')));

        $optionsRaw = $request->input('options', '');
        $optionsText = is_string($optionsRaw) ? $optionsRaw : '';

        $sortRaw = $request->input('sort_order');
        $sortOrder = null;

        if ($sortRaw !== null && trim((string) $sortRaw) !== '') {
            $converted = trim(PersianDigits::toLatin((string) $sortRaw));
            $sortOrder = $converted === '' ? null : $converted;
        }

        $isRequired = $request->has('is_required')
            ? filter_var($request->input('is_required'), FILTER_VALIDATE_BOOLEAN)
            : false;

        $keyUnique = Rule::unique('form_questions', 'key')->where('form_template_id', $template->id);

        if ($question !== null) {
            $keyUnique->ignore($question->id);
        }

        $data = [
            'key' => $key,
            'label' => $label,
            'type' => $type,
            'options' => $optionsText,
            'is_required' => $isRequired,
            'sort_order' => $sortOrder,
        ];

        $validator = Validator::make($data, [
            'key' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9_\-\.]+$/', $keyUnique],
            'label' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(self::TYPE_LABELS))],
            'options' => ['nullable', 'string', 'max:4000'],
            'is_required' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ], $this->questionValidationMessages());

        $validator->after(function ($validator) use ($type, $optionsText): void {
            if (in_array($type, self::OPTION_TYPES, true) && $this->parseOptions($optionsText, $type) === null) {
                $validator->errors()->add('options', 'برای سوال تک‌گزینه‌ای یا چندگزینه‌ای حداقل یک گزینه بنویسید (هر گزینه در یک خط جدا).');
            }
        });

        $validated = $validator->validate();

        $finalType = (string) $validated['type'];
        $parsedOptions = $this->parseOptions($optionsText, $finalType);

        if ($validated['sort_order'] !== null) {
            $finalSortOrder = (int) $validated['sort_order'];
        } elseif ($question !== null) {
            $finalSortOrder = (int) $question->sort_order;
        } else {
            $maxSort = FormQuestion::query()
                ->where('form_template_id', $template->id)
                ->max('sort_order');

            $finalSortOrder = ((int) $maxSort) + 1;
        }

        return [
            'key' => (string) $validated['key'],
            'label' => (string) $validated['label'],
            'type' => $finalType,
            'options' => $parsedOptions,
            'is_required' => (bool) ($validated['is_required'] ?? false),
            'sort_order' => $finalSortOrder,
        ];
    }

    /**
     * Parse newline-separated option lines into a clean, unique JSON-ready array.
     * Non-choice question types never carry options (returns null).
     *
     * @return array<int, string>|null
     */
    private function parseOptions(string $raw, string $type): ?array
    {
        if (! in_array($type, self::OPTION_TYPES, true)) {
            return null;
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw);

        if ($lines === false) {
            return null;
        }

        $options = [];

        foreach ($lines as $line) {
            $value = trim($line);

            if ($value === '') {
                continue;
            }

            if (! in_array($value, $options, true)) {
                $options[] = $value;
            }
        }

        return $options === [] ? null : array_values($options);
    }

    /**
     * @return array<string, string>
     */
    private function templateValidationMessages(): array
    {
        return [
            'title.required' => 'عنوان قالب فرم را بنویسید.',
            'title.max' => 'عنوان قالب فرم حداکثر ۱۹۰ کاراکتر است.',
            'service_id.required' => 'خدمت مربوط به این فرم را انتخاب کنید.',
            'service_id.integer' => 'خدمت انتخاب‌شده معتبر نیست.',
            'service_id.exists' => 'خدمت انتخاب‌شده پیدا نشد.',
            'service_category_id.integer' => 'دستهٔ خدمت انتخاب‌شده معتبر نیست.',
            'service_category_id.exists' => 'دستهٔ خدمت انتخاب‌شده پیدا نشد.',
            'version.integer' => 'شماره نسخه باید عدد صحیح باشد.',
            'version.min' => 'شماره نسخه حداقل ۱ است.',
            'version.max' => 'شماره نسخه حداکثر ۹۹۹ است.',
            'is_active.boolean' => 'وضعیت فعال بودن فرم معتبر نیست.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function questionValidationMessages(): array
    {
        return [
            'key.required' => 'کلید سوال را وارد کنید (حروف انگلیسی، عدد، خط تیره یا زیرخط).',
            'key.max' => 'کلید سوال حداکثر ۱۹۰ کاراکتر است.',
            'key.regex' => 'کلید سوال فقط می‌تواند شامل حروف انگلیسی، اعداد، خط تیره، نقطه و زیرخط باشد (مثلاً safety_pregnant).',
            'key.unique' => 'این کلید قبلاً برای سوال دیگری در همین فرم استفاده شده است.',
            'label.required' => 'متن (برچسب) سوال را بنویسید.',
            'label.max' => 'متن سوال حداکثر ۲۵۵ کاراکتر است.',
            'type.required' => 'نوع سوال را انتخاب کنید.',
            'type.in' => 'نوع سوال باید یکی از text / textarea / number / date / boolean / select / multiselect باشد.',
            'options.max' => 'متن گزینه‌ها حداکثر ۴۰۰۰ کاراکتر است.',
            'is_required.boolean' => 'وضعیت الزامی بودن سوال معتبر نیست.',
            'sort_order.integer' => 'ترتیب نمایش باید عدد صحیح باشد.',
            'sort_order.min' => 'ترتیب نمایش نمی‌تواند منفی باشد.',
            'sort_order.max' => 'ترتیب نمایش حداکثر ۱۰۰۰۰۰ است.',
        ];
    }
}
