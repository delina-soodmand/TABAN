<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Class BlogPost
 *
 * Table: blog_posts
 * Migration: 2026_01_02_000004_create_blog_posts_and_contact_messages_tables
 *
 * @property int $id
 * @property int|null $author_staff_user_id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string $body
 * @property string|null $cover_image_path
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string $status
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string|null $deleted_at
 *
 * @property StaffUser|null $author_staff_user
 *
 * @package App\Models
 */
class BlogPost extends Model
{
    use SoftDeletes;

    protected $table = 'blog_posts';

    protected $casts = [
        'author_staff_user_id' => 'int',
        'published_at' => 'datetime',
    ];

    protected $fillable = [
        'author_staff_user_id',
        'title',
        'slug',
        'excerpt',
        'body',
        'cover_image_path',
        'meta_title',
        'meta_description',
        'status',
        'published_at',
    ];

    public function author_staff_user(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'author_staff_user_id');
    }
}
