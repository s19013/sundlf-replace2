<?php

namespace App\Models;

use App\Models\Concerns\SyncsEntryHasTags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $bookmark_id
 * @property int $tag_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class BookmarkTag extends Pivot
{
    use SyncsEntryHasTags;

    protected $table = 'bookmark_tags';

    /**
     * @return Builder<Bookmark>
     */
    protected function parentEntryQuery(): Builder
    {
        return Bookmark::withTrashed()->whereKey($this->bookmark_id);
    }
}
