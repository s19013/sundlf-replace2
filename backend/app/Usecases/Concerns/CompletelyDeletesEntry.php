<?php

namespace App\Usecases\Concerns;

use App\Models\Bookmark;
use App\Models\Memo;
use App\Models\Tag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait CompletelyDeletesEntry
{
    /**
     * エントリー1件を完全削除(物理削除)する。メモの場合は、紐付いていたタグの使用回数を減算する。
     *
     * 行ロックを取ってから条件を確認し直すため、同時に復元・完全削除されていた場合は何もしない。
     *
     * @param  Builder<Memo>|Builder<Bookmark>  $query  対象1件と、削除してよい条件(ゴミ箱内など)で絞り込んだクエリ
     * @return bool 削除した場合はtrue、条件に合う行が無かった場合はfalse
     */
    private function completelyDelete(Builder $query): bool
    {
        return DB::transaction(function () use ($query): bool {
            // 削除に必要なのは主キーだけなので、本文などの大きなカラムは読み込まない
            $locked = $query->lockForUpdate()->first(['id']);

            if ($locked === null) {
                return false;
            }

            // tags.countは紐づくメモの数なので、ブックマークの削除では減算しない
            if ($locked instanceof Memo) {
                // 中間テーブルの紐付けは物理削除で消えるため、先にタグを取得して使用回数を減算する
                $tagIds = $locked->tags()->pluck('tags.id');

                if ($tagIds->isNotEmpty()) {
                    Tag::whereIn('id', $tagIds)->decrement('count');
                }
            }

            // ON DELETE CASCADE を使って中間テーブルのデータも削除される
            $locked->forceDelete();

            return true;
        });
    }
}
