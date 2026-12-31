<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\FormTemplate;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pre-appointment forms (form_templates + form_questions).
 * Read-only overview: every template with its service/category and questions.
 */
class FormController extends Controller
{
    use InteractsWithAdminPanel;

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

        $typeLabels = [
            'text' => 'متن کوتاه',
            'textarea' => 'متن بلند',
            'number' => 'عدد',
            'date' => 'تاریخ',
            'boolean' => 'بله / خیر',
            'select' => 'انتخاب تک‌گزینه‌ای',
            'multiselect' => 'انتخاب چندگزینه‌ای',
        ];

        return view('admin.pages.forms.index', array_merge([
            'templates' => $templates,
            'search' => $search,
            'typeLabels' => $typeLabels,
        ], $this->adminLayoutData()));
    }
}
