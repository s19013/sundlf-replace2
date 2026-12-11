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
 * @property string $body
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon $edited_at
 * @property bool $has_tags
 * @property-read bool $is_deadline_approaching
 * @property-read bool $is_in_trash
 * @property-read \App\Models\MemoStatus|null $status
 * @property-read \App\Models\MemoTag|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Tag> $tags
 * @property-read int|null $tags_count
 */
class Memo extends Entry
{
    /** @use HasFactory<\Database\Factories\MemoFactory> */
    use HasFactory;

    /**
     * 旧システムでは`article`という名前だった名残でテーブル名がクラス名の規約と一致しない。
     */
    protected $table = 'articles';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'title',
        'body',
        'star',
    ];

    /**
     * @return list<string>
     */
    protected function editableAttributes(): array
    {
        return ['title', 'body', 'star'];
    }

    /**
     * @return BelongsToMany<Tag, $this, MemoTag>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'article_tags', 'article_id', 'tag_id')
            ->using(MemoTag::class)
            ->withTimestamps();
    }

    /**
     * @return HasOne<MemoStatus, $this>
     */
    public function status(): HasOne
    {
        return $this->hasOne(MemoStatus::class, 'article_id');
    }
}
