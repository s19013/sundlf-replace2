<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-require-extends Model
 *
 * @property int $count
 */
trait HasIncrementableCount
{
    /**
     * 閲覧数(count)を +1 する。
     * 本体の行を更新するので updated_at は変わるが、編集ではないので edited_at は変わらない。
     */
    public function countIncrease(): void
    {
        $this->increment('count');
    }
}
