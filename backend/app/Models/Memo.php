<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int $user_id
 * @property int $count
 * @property int $stars
 * @property string $title
 * @property string|null $body
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon $edited_at
 * @property bool $has_tags
 * @property-read bool $is_deadline_approaching
 * @property-read bool $is_in_trash
 * @property-read \App\Models\MemoTag|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Tag> $tags
 * @property-read int|null $tags_count
 */
class Memo extends Entry
{
    /** @use HasFactory<\Database\Factories\MemoFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'title',
        'body',
        'stars',
    ];

    /**
     * @return list<string>
     */
    protected function editableAttributes(): array
    {
        return ['title', 'body', 'stars'];
    }

    /**
     * @return BelongsToMany<Tag, $this, MemoTag>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'memo_tags')
            ->using(MemoTag::class)
            ->withTimestamps();
    }
}
