<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\InteractsWithAdminPanel;
use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Support\PersianDigits;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Blog posts for the public site (blog_posts).
 * status enum: draft, published, archived. Soft deletes are respected.
 */
class BlogPostController extends Controller
{
    use InteractsWithAdminPanel;

    /** @var array<int, string> */
    private const STATUSES = ['draft', 'published', 'archived'];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        if (! in_array($status, self::STATUSES, true)) {
            $status = '';
        }

        $query = BlogPost::query()->with('author_staff_user');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $like = '%' . PersianDigits::toLatin($search) . '%';

            $query->where(function (EloquentBuilder $q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('excerpt', 'like', $like);
            });
        }

        $posts = $query
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.pages.posts.index', array_merge([
            'posts' => $posts,
            'search' => $search,
            'status' => $status,
            'statusLabels' => $this->statusLabels(),
        ], $this->adminLayoutData()));
    }

    public function create(): View
    {
        return view('admin.pages.posts.create', array_merge([
            'post' => new BlogPost(),
            'statusLabels' => $this->statusLabels(),
        ], $this->adminLayoutData()));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        $slug = $validated['slug'] ?? '';
        if ($slug === '') {
            $slug = $this->uniqueSlug($validated['title']);
        }

        $status = (string) $validated['status'];

        $post = BlogPost::query()->create([
            'author_staff_user_id' => auth('staff')->id(),
            'title' => $validated['title'],
            'slug' => $slug,
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'],
            'cover_image_path' => $validated['cover_image_path'] ?? null,
            'meta_title' => $validated['meta_title'] ?? null,
            'meta_description' => $validated['meta_description'] ?? null,
            'status' => $status,
            'published_at' => $status === 'published' ? now() : null,
        ]);

        $this->writeAuditLog(
            $request,
            'blog_post.created',
            $post,
            null,
            [],
            ['blog_post_id' => (int) $post->id, 'title' => $post->title, 'slug' => $post->slug, 'status' => $post->status],
        );

        return redirect()
            ->route('admin.posts.index')
            ->with('success', 'مقاله «' . $post->title . '» ثبت شد.');
    }

    public function edit(BlogPost $post): View
    {
        return view('admin.pages.posts.edit', array_merge([
            'post' => $post,
            'statusLabels' => $this->statusLabels(),
        ], $this->adminLayoutData()));
    }

    public function update(Request $request, BlogPost $post): RedirectResponse
    {
        $validated = $this->validated($request, $post);

        $slug = $validated['slug'] ?? '';
        if ($slug === '') {
            $slug = $post->slug !== '' ? $post->slug : $this->uniqueSlug($validated['title'], (int) $post->id);
        }

        $old = [
            'title' => $post->title,
            'slug' => $post->slug,
            'status' => $post->status,
            'published_at' => $post->published_at?->toDateTimeString(),
        ];

        $status = (string) $validated['status'];

        $post->title = $validated['title'];
        $post->slug = $slug;
        $post->excerpt = $validated['excerpt'] ?? null;
        $post->body = $validated['body'];
        $post->cover_image_path = $validated['cover_image_path'] ?? null;
        $post->meta_title = $validated['meta_title'] ?? null;
        $post->meta_description = $validated['meta_description'] ?? null;
        $post->status = $status;

        if ($status === 'published') {
            $post->published_at = $post->published_at ?? now();
        } elseif ($status === 'draft') {
            $post->published_at = null;
        }

        $post->save();

        $this->writeAuditLog(
            $request,
            'blog_post.updated',
            $post,
            null,
            $old,
            [
                'blog_post_id' => (int) $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'status' => $post->status,
                'published_at' => $post->published_at?->toDateTimeString(),
            ],
        );

        return redirect()
            ->route('admin.posts.index')
            ->with('success', 'مقاله «' . $post->title . '» به‌روزرسانی شد.');
    }

    /**
     * PATCH /admin/posts/{post}/toggle-publish
     * published -> archived (removed from the public list); anything else -> published.
     */
    public function togglePublish(Request $request, BlogPost $post): RedirectResponse
    {
        $oldStatus = (string) $post->status;

        if ($oldStatus === 'published') {
            $post->status = 'archived';
            $action = 'blog_post.archived';
        } else {
            $post->status = 'published';
            $post->published_at = $post->published_at ?? now();
            $action = 'blog_post.published';
        }

        $post->save();

        $this->writeAuditLog(
            $request,
            $action,
            $post,
            null,
            ['status' => $oldStatus],
            [
                'blog_post_id' => (int) $post->id,
                'status' => $post->status,
                'published_at' => $post->published_at?->toDateTimeString(),
            ],
        );

        return back()->with('success', $post->status === 'published'
            ? 'مقاله منتشر شد.'
            : 'انتشار مقاله برداشته شد (بایگانی).');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?BlogPost $post = null): array
    {
        $request->merge([
            'title' => trim((string) $request->input('title', '')),
            'slug' => trim(PersianDigits::toLatin((string) $request->input('slug', ''))) ?: null,
            'excerpt' => trim((string) $request->input('excerpt', '')) ?: null,
            'cover_image_path' => trim((string) $request->input('cover_image_path', '')) ?: null,
            'meta_title' => trim((string) $request->input('meta_title', '')) ?: null,
            'meta_description' => trim((string) $request->input('meta_description', '')) ?: null,
        ]);

        $slugUnique = Rule::unique('blog_posts', 'slug');

        if ($post !== null) {
            $slugUnique->ignore($post->id);
        }

        return $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:190', 'regex:/^[\p{L}\p{N}\-\_]+$/u', $slugUnique],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:60000'],
            'cover_image_path' => ['nullable', 'string', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:190'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'status' => ['required', 'string', Rule::in(self::STATUSES)],
        ], [
            'title.required' => 'عنوان مقاله را بنویسید.',
            'title.max' => 'عنوان مقاله حداکثر ۱۹۰ کاراکتر است.',
            'slug.unique' => 'این نامک (slug) قبلاً برای مقالهٔ دیگری استفاده شده است.',
            'slug.regex' => 'نامک فقط می‌تواند شامل حروف، اعداد، خط تیره و زیرخط باشد.',
            'body.required' => 'متن مقاله را بنویسید.',
            'status.required' => 'وضعیت مقاله را انتخاب کنید.',
            'status.in' => 'وضعیت انتخاب‌شده معتبر نیست.',
        ]);
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title);

        if ($base === '') {
            $base = 'post-' . time();
        }

        $candidate = $base;
        $counter = 2;

        while (true) {
            $exists = BlogPost::withTrashed()
                ->where('slug', $candidate)
                ->when($ignoreId !== null, static fn (EloquentBuilder $q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if (! $exists) {
                return $candidate;
            }

            $candidate = $base . '-' . $counter;
            $counter++;
        }
    }

    /**
     * @return array<string, string>
     */
    private function statusLabels(): array
    {
        return [
            'draft' => 'پیش‌نویس',
            'published' => 'منتشر شده',
            'archived' => 'بایگانی شده',
        ];
    }
}
