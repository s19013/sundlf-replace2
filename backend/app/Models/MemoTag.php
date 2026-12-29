<?php

namespace App\Models;

use App\Models\Concerns\SyncsEntryHasTags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $memo_id
 * @property int $tag_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class MemoTag extends Pivot
{
    use SyncsEntryHasTags;

    /**
     * Pivotの既定のテーブル名は単数形(memo_tag)になるため明示する。
     */
    protected $table = 'memo_tags';

    /**
     * @return Builder<Memo>
     */
    protected function parentEntryQuery(): Builder
    {
        return Memo::withTrashed()->whereKey($this->memo_id);
    }
}
