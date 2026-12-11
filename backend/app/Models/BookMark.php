<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $user_id
 * @property int $count
 * @property int $star
 * @property string $title
 * @property string $url
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon $edited_at
 * @property bool $has_tags
 * @property-read bool $is_deadline_approaching
 * @property-read bool $is_in_trash
 * @property-read \App\Models\BookMarkStatus|null $status
 * @property-read \App\Models\BookMarkTag|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Tag> $tags
 * @property-read int|null $tags_count
 */
class BookMark extends Entry
{
    /** @use HasFactory<\Database\Factories\BookMarkFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'title',
        'url',
        'star',
    ];

    /**
     * @return list<string>
     */
    protected function editableAttributes(): array
    {
        return ['title', 'url', 'star'];
    }

    /**
     * @return BelongsToMany<Tag, $this, BookMarkTag>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'book_mark_tags', 'book_mark_id', 'tag_id')
            ->using(BookMarkTag::class)
            ->withTimestamps();
    }

    /**
     * @return HasOne<BookMarkStatus, $this>
     */
    public function status(): HasOne
    {
        return $this->hasOne(BookMarkStatus::class);
    }
}
